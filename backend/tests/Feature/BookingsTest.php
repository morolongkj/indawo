<?php

namespace Tests\Feature;

use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Customers\Models\CustomerModel;
use Tests\Support\TestCase;

final class BookingsTest extends TestCase
{
    public function testPublicGuestCanQuoteAndPlaceManualApprovalRequest(): void
    {
        $tenant = $this->createTenant('Public Booking');
        $fixture = $this->fixture($tenant, 'hourly', 125);
        [$start, $end] = $this->futureWindow(10, 12);
        $slug = $tenant['tenant']['slug'];

        $options = $this->expect($this->api('get', "public/{$slug}/booking-options"), 200)['data'];
        $this->assertSame('manual_approval', $options['policy']);
        $this->assertTrue($options['guest_checkout']);

        $availability = $this->expect($this->api('post', "public/{$slug}/availability", null, [
            'resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end, 'quantity' => 1,
        ]), 200)['data'];
        $this->assertTrue($availability['available']);
        $this->assertSame([], $availability['conflicts']);

        $quote = $this->expect($this->api('post', "public/{$slug}/pricing/quote", null, [
            'resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end, 'quantity' => 1,
        ]), 200)['data'];
        $this->assertSame(250.0, (float) $quote['total']);

        $request = $this->expect($this->api('post', "public/{$slug}/bookings", null, [
            'title' => 'Community planning session', 'attendee_count' => 20,
            'customer' => ['name' => 'Public Guest', 'email' => 'guest@example.test', 'phone' => '+266 5000 0000'],
            'items' => [['resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end, 'quantity' => 1, 'total' => 1]],
        ]), 201)['data'];
        $this->assertSame('pending', $request['status']);
        $this->assertSame('manual_approval', $request['policy']);
        $this->assertSame(250.0, (float) $request['total']);
        $this->assertNotEmpty($request['hold_expires_at']);
        $this->assertArrayNotHasKey('customer', $request);

        $list = $this->expect($this->api('get', 'bookings', $tenant['token']), 200)['data'];
        $this->assertSame('public_booking_page', $list[0]['source']);
        $this->assertSame('Public Guest', $list[0]['customer']['name']);
    }

    public function testPublicPolicyAndResourceApprovalDetermineDisposition(): void
    {
        $tenant = $this->createTenant('Public Policy');
        $fixture = $this->fixture($tenant, 'hourly', 100);
        $settings = $this->expect($this->api('put', 'booking-settings', $tenant['token'], [
            'public_policy' => 'instant_confirmation', 'default_hold_minutes' => 30,
        ]), 200)['data'];
        $this->assertSame('instant_confirmation', $settings['public_policy']);
        $this->assertSame(30, (int) $settings['default_hold_minutes']);
        [$start, $end] = $this->futureWindow(8, 9);
        $slug = $tenant['tenant']['slug'];
        $payload = [
            'customer' => ['name' => 'Instant Guest', 'email' => 'instant@example.test', 'phone' => '50000001'],
            'items' => [['resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end]],
        ];

        $instant = $this->expect($this->api('post', "public/{$slug}/bookings", null, $payload), 201)['data'];
        $this->assertSame('confirmed', $instant['status']);
        $this->assertNull($instant['hold_expires_at']);

        [$start2, $end2] = $this->futureWindow(11, 12);
        $this->expect($this->api('put', "resources/{$fixture['resource_id']}", $tenant['token'], ['requires_approval' => true]), 200);
        $payload['customer']['email'] = 'approval@example.test';
        $payload['items'][0]['start'] = $start2;
        $payload['items'][0]['end'] = $end2;
        $approval = $this->expect($this->api('post', "public/{$slug}/bookings", null, $payload), 201)['data'];
        $this->assertSame('pending', $approval['status']);
        $this->assertSame('manual_approval', $approval['policy']);
    }

    public function testPublicBookingRejectsPrivateResourcesAndRollsBackConflicts(): void
    {
        $tenant = $this->createTenant('Public Security');
        $fixture = $this->fixture($tenant, 'hourly', 100);
        [$start, $end] = $this->futureWindow(13, 15);
        $slug = $tenant['tenant']['slug'];
        $payload = [
            'customer' => ['name' => 'First Guest', 'email' => 'first@example.test', 'phone' => '50000002'],
            'items' => [['resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end]],
        ];
        $this->expect($this->api('post', "public/{$slug}/bookings", null, $payload), 201);
        $customerCount = (new CustomerModel())->forTenant($tenant['tenant']['id'])->countAllResults();

        $payload['customer'] = ['name' => 'Second Guest', 'email' => 'second@example.test', 'phone' => '50000003'];
        $this->assertApiError($this->api('post', "public/{$slug}/bookings", null, $payload), 409, 'BOOKING_UNAVAILABLE');
        $this->assertSame($customerCount, (new CustomerModel())->forTenant($tenant['tenant']['id'])->countAllResults());

        $this->expect($this->api('put', "resources/{$fixture['resource_id']}", $tenant['token'], ['publicly_bookable' => false]), 200);
        $this->assertApiError($this->api('post', "public/{$slug}/pricing/quote", null, [
            'resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end,
        ]), 404);

        service('featureService')->set($tenant['tenant']['id'], 'public_booking', false);
        $this->assertApiError($this->api('get', "public/{$slug}/booking-options"), 404);
    }

    public function testDraftPricingAndBookingLifecycle(): void
    {
        $tenant = $this->createTenant('Booking Lifecycle');
        $fixture = $this->fixture($tenant, 'hourly', 100);
        [$start, $end] = $this->futureWindow(10, 12);

        $booking = $this->createBooking($tenant['token'], $fixture, $start, $end, 1, [
            'unit_price' => 0, 'subtotal' => 0, 'total' => 0,
        ]);
        $this->assertSame('draft', $booking['status']);
        $this->assertSame(200.0, (float) $booking['total']);
        $this->assertSame(200.0, (float) $booking['items'][0]['total']);
        $this->assertStringStartsWith('BKG-', $booking['booking_number']);

        $pending = $this->expect($this->api('post', "bookings/{$booking['id']}/submit", $tenant['token']), 200)['data'];
        $this->assertSame('pending', $pending['status']);

        $confirmed = $this->expect($this->api('post', "bookings/{$booking['id']}/confirm", $tenant['token']), 200)['data'];
        $this->assertSame('confirmed', $confirmed['status']);

        $checkedIn = $this->expect($this->api('post', "bookings/{$booking['id']}/check-in", $tenant['token']), 200)['data'];
        $this->assertSame('checked_in', $checkedIn['status']);
        $completed = $this->expect($this->api('post', "bookings/{$booking['id']}/complete", $tenant['token']), 200)['data'];
        $this->assertSame('completed', $completed['status']);
        $this->assertCount(5, $completed['status_history']);
    }

    public function testSubmittedBookingsPreventDoubleBookingAndCancellationReleasesInventory(): void
    {
        $tenant = $this->createTenant('Booking Conflict');
        $fixture = $this->fixture($tenant, 'hourly', 100);
        [$start, $end] = $this->futureWindow(9, 11);

        $first = $this->createBooking($tenant['token'], $fixture, $start, $end);
        $this->expect($this->api('post', "bookings/{$first['id']}/submit", $tenant['token']), 200);

        $second = $this->createBooking($tenant['token'], $fixture, $start, $end);
        $this->assertApiError($this->api('post', "bookings/{$second['id']}/submit", $tenant['token']), 409, 'BOOKING_UNAVAILABLE');

        $this->expect($this->api('post', "bookings/{$first['id']}/cancel", $tenant['token'], ['reason' => 'Customer changed plans']), 200);
        $submitted = $this->expect($this->api('post', "bookings/{$second['id']}/submit", $tenant['token']), 200)['data'];
        $this->assertSame('pending', $submitted['status']);
    }

    public function testQuantityInventoryAllowsPartialConcurrentBookings(): void
    {
        $tenant = $this->createTenant('Booking Quantity');
        $fixture = $this->fixture($tenant, 'quantity', 25, 5);
        [$start, $end] = $this->futureWindow(8, 10);

        $a = $this->createBooking($tenant['token'], $fixture, $start, $end, 3);
        $b = $this->createBooking($tenant['token'], $fixture, $start, $end, 2);
        $c = $this->createBooking($tenant['token'], $fixture, $start, $end, 1);
        $this->expect($this->api('post', "bookings/{$a['id']}/submit", $tenant['token']), 200);
        $this->expect($this->api('post', "bookings/{$b['id']}/submit", $tenant['token']), 200);
        $this->assertApiError($this->api('post', "bookings/{$c['id']}/submit", $tenant['token']), 409, 'BOOKING_UNAVAILABLE');
    }

    public function testNightlyItemUsesNightCount(): void
    {
        $tenant = $this->createTenant('Booking Nights');
        $fixture = $this->fixture($tenant, 'nightly', 950);
        $checkIn = date('Y-m-d', strtotime('+20 days'));
        $checkOut = date('Y-m-d', strtotime('+23 days'));

        $booking = $this->createBooking($tenant['token'], $fixture, $checkIn, $checkOut);
        $this->assertSame(2850.0, (float) $booking['total']);
        $this->assertSame(3, $booking['items'][0]['pricing_snapshot']['window']['units']);
        $this->assertSame('night', $booking['items'][0]['pricing_snapshot']['window']['unit']);
        $this->assertSame($checkIn, $booking['items'][0]['check_in_date']);
        $this->assertSame($checkOut, $booking['items'][0]['check_out_date']);
    }

    public function testBookingRecordsAndReferencesAreTenantIsolated(): void
    {
        $a = $this->createTenant('Booking Tenant A');
        $b = $this->createTenant('Booking Tenant B');
        $fixtureA = $this->fixture($a, 'hourly', 100);
        $fixtureB = $this->fixture($b, 'hourly', 100);
        [$start, $end] = $this->futureWindow(10, 11);
        $booking = $this->createBooking($a['token'], $fixtureA, $start, $end);

        $this->assertApiError($this->api('get', "bookings/{$booking['id']}", $b['token']), 404);
        $this->assertApiError($this->api('put', "bookings/{$booking['id']}", $b['token'], ['title' => 'Hijacked']), 404);
        $this->assertApiError($this->api('post', 'bookings', $b['token'], [
            'customer_id' => $fixtureA['customer_id'], 'branch_id' => $fixtureB['branch_id'], 'title' => 'Foreign customer',
            'items' => [['resource_id' => $fixtureB['resource_id'], 'start' => $start, 'end' => $end]],
        ]), 422);
        $this->assertApiError($this->api('post', 'bookings', $b['token'], [
            'customer_id' => $fixtureB['customer_id'], 'branch_id' => $fixtureB['branch_id'], 'title' => 'Foreign resource',
            'items' => [['resource_id' => $fixtureA['resource_id'], 'start' => $start, 'end' => $end]],
        ]), 422);
    }

    public function testExpiredTentativeHoldStopsOccupyingInventory(): void
    {
        $tenant = $this->createTenant('Booking Hold');
        $fixture = $this->fixture($tenant, 'hourly', 100);
        [$start, $end] = $this->futureWindow(13, 15);
        $first = $this->createBooking($tenant['token'], $fixture, $start, $end);
        $hold = date('Y-m-d H:i:s', strtotime('+4 hours'));
        $this->expect($this->api('post', "bookings/{$first['id']}/submit", $tenant['token'], ['hold_expires_at' => $hold]), 200);

        $second = $this->createBooking($tenant['token'], $fixture, $start, $end);
        $this->assertApiError($this->api('post', "bookings/{$second['id']}/submit", $tenant['token']), 409, 'BOOKING_UNAVAILABLE');

        (new BookingModel())->forTenant($tenant['tenant']['id'])->update($first['id'], ['hold_expires_at' => date('Y-m-d H:i:s', strtotime('-1 hour'))]);
        $this->expect($this->api('post', "bookings/{$second['id']}/submit", $tenant['token']), 200);
    }

    public function testBranchRestrictedUserCannotReferenceAnotherBranchResource(): void
    {
        $tenant = $this->createTenant('Booking Branch Scope');
        $fixture = $this->fixture($tenant, 'hourly', 100);
        $otherBranch = $this->expect($this->api('post', 'branches', $tenant['token'], [
            'name' => 'Roma', 'code' => 'ROM', 'country' => 'LS', 'timezone' => 'Africa/Maseru',
        ]), 201)['data'];
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($row) => $row['default_booking_mode'] === 'hourly'));
        $foreignResource = $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $otherBranch['id'], 'resource_type_id' => $type['id'], 'name' => 'Roma Hall', 'code' => 'ROM-HALL',
            'booking_mode' => 'hourly', 'price' => 100, 'currency' => 'LSL',
        ]), 201)['data'];
        $officer = $this->createUser($tenant['tenant'], 'booking_officer', 'officer@booking-branch-scope.test', [$fixture['branch_id']]);
        [$start, $end] = $this->futureWindow(10, 12);

        $this->assertApiError($this->api('post', 'bookings', $officer['token'], [
            'branch_id' => $fixture['branch_id'], 'customer_id' => $fixture['customer_id'], 'title' => 'Cross branch attempt',
            'items' => [['resource_id' => $foreignResource['id'], 'start' => $start, 'end' => $end]],
        ]), 422);
    }

    private function fixture(array $tenant, string $mode, float $price, int $quantity = 1): array
    {
        $branches = $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'];
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($type) => $type['default_booking_mode'] === $mode));
        $customer = $this->expect($this->api('post', 'customers', $tenant['token'], [
            'type' => 'company', 'name' => 'Booking Contact', 'organisation_name' => 'Booking Customer Ltd',
        ]), 201)['data'];
        $resource = $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $branches[0]['id'], 'resource_type_id' => $type['id'], 'name' => ucfirst($mode) . ' Resource',
            'code' => 'R-' . strtoupper(substr($mode, 0, 3)), 'booking_mode' => $mode, 'quantity' => $quantity,
            'price' => $price, 'currency' => 'LSL', 'check_in_time' => '14:00', 'check_out_time' => '10:00',
            'publicly_bookable' => true,
        ]), 201)['data'];

        return ['branch_id' => $branches[0]['id'], 'customer_id' => $customer['id'], 'resource_id' => $resource['id']];
    }

    private function createBooking(string $token, array $fixture, string $start, string $end, int $quantity = 1, array $extraItem = []): array
    {
        return $this->expect($this->api('post', 'bookings', $token, [
            'branch_id' => $fixture['branch_id'], 'customer_id' => $fixture['customer_id'], 'title' => 'Leadership Conference',
            'source' => 'internal', 'attendee_count' => 100,
            'items' => [[
                'resource_id' => $fixture['resource_id'], 'start' => $start, 'end' => $end, 'quantity' => $quantity, ...$extraItem,
            ]],
        ]), 201)['data'];
    }

    private function futureWindow(int $startHour, int $endHour): array
    {
        $date = date('Y-m-d', strtotime('+10 days'));
        return [sprintf('%s %02d:00:00', $date, $startHour), sprintf('%s %02d:00:00', $date, $endHour)];
    }
}
