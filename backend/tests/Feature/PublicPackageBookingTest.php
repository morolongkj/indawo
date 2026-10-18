<?php

namespace Tests\Feature;

use App\Modules\Accommodation\Models\StayModel;
use App\Modules\Bookings\Models\BookingItemModel;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Catering\Models\CateringOrderModel;
use Tests\Support\TestCase;

/** One public request for a hall, a sports ground, rooms and catering → one booking. */
final class PublicPackageBookingTest extends TestCase
{
    private array $t;
    private string $slug;
    private string $branch;
    private array $hall;
    private array $ground;
    private array $roomType;
    private array $plan;
    private array $lunch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->createTenant('Package Resort');
        $this->slug = $this->t['tenant']['slug'];
        $token = $this->t['token'];
        $this->branch = $this->expect($this->api('get', 'branches', $token), 200)['data'][0]['id'];
        $types = $this->expect($this->api('get', 'resource-types', $token), 200)['data'];
        $type = static fn (string $mode) => current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === $mode));
        $this->hall = $this->expect($this->api('post', 'resources', $token, [
            'branch_id' => $this->branch, 'resource_type_id' => $type('hourly')['id'], 'name' => 'Main Hall', 'code' => 'HALL',
            'booking_mode' => 'hourly', 'price' => 500, 'currency' => 'LSL', 'publicly_bookable' => true, 'capacity' => 200,
        ]), 201)['data'];
        $this->ground = $this->expect($this->api('post', 'resources', $token, [
            'branch_id' => $this->branch, 'resource_type_id' => $type('daily')['id'], 'name' => 'Sports Ground', 'code' => 'GRND',
            'booking_mode' => 'daily', 'price' => 1200, 'currency' => 'LSL', 'publicly_bookable' => true,
        ]), 201)['data'];
        $this->roomType = $this->expect($this->api('post', 'accommodation/room-types', $token, [
            'branch_id' => $this->branch, 'name' => 'Standard Room', 'code' => 'STD', 'maximum_adults' => 2, 'maximum_children' => 0,
            'maximum_occupancy' => 2, 'base_rate' => 700, 'currency' => 'LSL', 'minimum_stay_nights' => 1, 'publicly_bookable' => true,
        ]), 201)['data'];
        foreach (['101', '102', '103'] as $number) {
            $this->expect($this->api('post', 'accommodation/rooms', $token, ['branch_id' => $this->branch, 'room_type_id' => $this->roomType['id'], 'room_number' => $number, 'floor' => '1']), 201);
        }
        $this->plan = $this->expect($this->api('post', 'accommodation/rate-plans', $token, ['name' => 'Room only', 'code' => 'RO', 'refundable' => true, 'active' => true]), 201)['data'];
        $this->lunch = $this->expect($this->api('post', 'catering/packages', $token, ['name' => 'Conference lunch', 'meal_type' => 'lunch', 'pricing_type' => 'per_person', 'price' => 180, 'minimum_quantity' => 10]), 200)['data'];
        $this->expect($this->api('post', 'catering/packages', $token, ['name' => 'Chef special', 'meal_type' => 'dinner', 'pricing_type' => 'custom', 'price' => 0]), 200);
    }

    public function testPublicCateringListsOnlyFixedPricePackages(): void
    {
        $packages = $this->expect($this->api('get', "public/{$this->slug}/catering/packages"), 200)['data'];
        $this->assertSame(['Conference lunch'], array_column($packages, 'name'));
        $this->assertSame(180.0, (float) $packages[0]['price']);
    }

    public function testQuoteSumsSpacesStayAndCatering(): void
    {
        $quote = $this->expect($this->api('post', "public/{$this->slug}/package-bookings/quote", null, $this->payload()), 200)['data'];

        $this->assertSame(['space', 'space', 'stay', 'catering'], array_column($quote['lines'], 'type'));
        // Hall 4h × 500 + ground 1 day × 1200 + 2 rooms × 2 nights × 700 + 40 lunches × 180
        $this->assertSame(2000.0 + 1200.0 + 2800.0 + 7200.0, (float) $quote['total']);
    }

    public function testPackageRequestCreatesOneBookingWithStayAndCatering(): void
    {
        $this->expect($this->api('put', 'booking-settings', $this->t['token'], ['public_policy' => 'instant_confirmation', 'default_hold_minutes' => 60]), 200);

        $result = $this->expect($this->api('post', "public/{$this->slug}/package-bookings", null, [
            ...$this->payload(), 'title' => 'Sports & leadership retreat', 'attendee_count' => 40,
            'customer' => ['name' => 'Retreat Organiser', 'email' => 'organiser@example.test', 'phone' => '+266 5000 1111'],
        ]), 201)['data'];
        $this->assertSame('confirmed', $result['status'], json_encode($result));
        $this->assertSame(13200.0, (float) $result['total']);
        $this->assertSame(7200.0, (float) $result['catering_total']);

        $tenantId = $this->t['tenant']['id'];
        $booking = (new BookingModel())->forTenant($tenantId)->where('booking_number', $result['booking_number'])->first();
        $this->assertSame('Sports & leadership retreat', $booking['title']);
        $resources = array_column((new BookingItemModel())->forTenant($tenantId)->where('booking_id', $booking['id'])->findAll(), 'resource_id');
        $this->assertContains($this->hall['id'], $resources);
        $this->assertContains($this->ground['id'], $resources);
        $this->assertContains($this->roomType['inventory_resource_id'], $resources);

        $stay = (new StayModel())->forTenant($tenantId)->where('booking_id', $booking['id'])->first();
        $this->assertSame('confirmed', $stay['status']);
        $order = (new CateringOrderModel())->forTenant($tenantId)->where('booking_id', $booking['id'])->first();
        $this->assertSame('confirmed', $order['status']);
        $this->assertSame('public_package', $order['source']);

        // Cancelling the booking cancels the package's catering.
        $this->expect($this->api('post', "bookings/{$booking['id']}/cancel", $this->t['token'], ['reason' => 'Event postponed']), 200);
        $this->assertSame('cancelled', (new CateringOrderModel())->forTenant($tenantId)->find($order['id'])['status']);
    }

    public function testUnavailablePartRollsBackTheWholePackage(): void
    {
        $customer = ['name' => 'First', 'email' => 'first@example.test', 'phone' => '1'];
        $this->expect($this->api('post', "public/{$this->slug}/bookings", null, [
            'customer' => $customer, 'items' => [['resource_id' => $this->ground['id'], 'start' => $this->day(), 'end' => $this->day()]],
        ]), 201);

        $this->assertApiError($this->api('post', "public/{$this->slug}/package-bookings", null, [
            ...$this->payload(), 'customer' => ['name' => 'Second', 'email' => 'second@example.test', 'phone' => '2'],
        ]), 409, 'BOOKING_UNAVAILABLE');
        $tenantId = $this->t['tenant']['id'];
        $this->assertSame(1, (new BookingModel())->forTenant($tenantId)->countAllResults());
        $this->assertSame(0, (new StayModel())->forTenant($tenantId)->countAllResults());
        $this->assertSame(0, (new CateringOrderModel())->forTenant($tenantId)->countAllResults());
    }

    public function testStayAndCateringWithoutSpacesAndValidation(): void
    {
        $payload = $this->payload();
        $result = $this->expect($this->api('post', "public/{$this->slug}/package-bookings", null, [
            'stay' => $payload['stay'], 'catering' => $payload['catering'],
            'customer' => ['name' => 'Stay Only', 'email' => 'stay@example.test', 'phone' => '3'],
        ]), 201)['data'];
        $this->assertSame('pending', $result['status']);
        $this->assertSame(10000.0, (float) $result['total']);

        $this->assertApiError($this->api('post', "public/{$this->slug}/package-bookings/quote", null, ['catering' => $payload['catering']]), 422);
        $this->assertApiError($this->api('post', "public/{$this->slug}/package-bookings/quote", null, [
            ...$payload, 'catering' => [['meal_package_id' => $this->lunch['id'], 'quantity' => 5, 'service_date' => $this->day()]],
        ]), 422);
        $this->assertApiError($this->api('post', "public/{$this->slug}/package-bookings/quote", null, [
            'items' => [['resource_id' => $this->roomType['inventory_resource_id'], 'start' => $this->day(), 'end' => $this->day(2)]],
        ]), 422);
    }

    private function payload(): array
    {
        return [
            'items' => [
                ['resource_id' => $this->hall['id'], 'start' => $this->day() . ' 09:00:00', 'end' => $this->day() . ' 13:00:00'],
                ['resource_id' => $this->ground['id'], 'start' => $this->day(), 'end' => $this->day()],
            ],
            'stay' => [
                'branch_id' => $this->branch, 'check_in' => $this->day(), 'check_out' => $this->day(2), 'adults' => 4, 'children' => 0,
                'rooms' => [['room_type_id' => $this->roomType['id'], 'rate_plan_id' => $this->plan['id'], 'quantity' => 2, 'adults' => 4, 'children' => 0]],
            ],
            'catering' => [['meal_package_id' => $this->lunch['id'], 'quantity' => 40, 'service_date' => $this->day(), 'service_time' => '12:30']],
        ];
    }

    private function day(int $offset = 0): string
    {
        return date('Y-m-d', strtotime('+' . (20 + $offset) . ' days'));
    }
}
