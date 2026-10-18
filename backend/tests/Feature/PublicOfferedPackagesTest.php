<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/** Booking packages marked public are offered, priced and requestable on the public page. */
final class PublicOfferedPackagesTest extends TestCase
{
    private array $t;
    private string $slug;
    private array $hall;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->createTenant('Package Offers');
        $this->slug = $this->t['tenant']['slug'];
        $branch = $this->expect($this->api('get', 'branches', $this->t['token']), 200)['data'][0]['id'];
        $types = $this->expect($this->api('get', 'resource-types', $this->t['token']), 200)['data'];
        $hourly = current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === 'hourly'));
        $this->hall = $this->expect($this->api('post', 'resources', $this->t['token'], [
            'branch_id' => $branch, 'resource_type_id' => $hourly['id'], 'name' => 'Main Hall', 'code' => 'HALL',
            'booking_mode' => 'hourly', 'price' => 500, 'currency' => 'LSL', 'capacity' => 200,
        ]), 201)['data'];
    }

    public function testOnlyActivePublicPackagesAreListedWithoutInternalLinks(): void
    {
        $this->package(['name' => 'Conference Day']);
        $this->package(['name' => 'Staff Party', 'is_public' => false]);
        $this->package(['name' => 'Retired', 'active' => false]);

        $listed = $this->expect($this->api('get', "public/{$this->slug}/offered-packages"), 200)['data'];
        $this->assertSame(['Conference Day'], array_column($listed, 'name'));
        $this->assertArrayNotHasKey('reference_id', $listed[0]['components'][0]);
        $this->assertSame('Main hall (full day)', $listed[0]['components'][0]['description']);
    }

    public function testQuoteRequestAndHold(): void
    {
        $package = $this->package();
        $window = ['start_date' => $this->day(), 'start_time' => '08:00', 'end_date' => $this->day(), 'end_time' => '17:00', 'guests' => 40];

        $quote = $this->expect($this->api('post', "public/{$this->slug}/offered-packages/{$package['id']}/quote", null, $window), 200)['data'];
        $this->assertSame(40, $quote['units']);
        $this->assertSame('guests', $quote['unit_label']);
        $this->assertSame(18000.0, (float) $quote['total']);
        $this->assertTrue($quote['available']);

        $result = $this->expect($this->api('post', "public/{$this->slug}/offered-packages/{$package['id']}/request", null, [
            ...$window, 'customer' => ['type' => 'company', 'organisation_name' => 'ABC Institute', 'name' => 'Palesa', 'email' => 'events@abc.test', 'phone' => '1'],
        ]), 201)['data'];
        $this->assertSame('quotation_sent', $result['status']);
        $this->assertNotNull($result['booking_number']);
        $this->assertNotNull($result['quotation_number']);
        $this->assertGreaterThanOrEqual(18000.0, (float) $result['total']); // package price, plus tax if the organisation charges it

        // The quotation carries the package price, not the hall's hourly price.
        $quotes = $this->expect($this->api('get', 'finance/quotations', $this->t['token']), 200)['data'];
        $this->assertSame('sent', $quotes[0]['status']);
        $detail = $this->expect($this->api('get', "finance/quotations/{$quotes[0]['id']}", $this->t['token']), 200)['data'];
        $this->assertSame(40, (int) $detail['items'][0]['quantity']);
        $this->assertSame(450.0, (float) $detail['items'][0]['unit_price']);

        // The hall is now held: the same dates are no longer available.
        $again = $this->expect($this->api('post', "public/{$this->slug}/offered-packages/{$package['id']}/quote", null, $window), 200)['data'];
        $this->assertFalse($again['available']);
        $this->assertApiError($this->api('post', "public/{$this->slug}/offered-packages/{$package['id']}/request", null, [
            ...$window, 'customer' => ['name' => 'Second', 'email' => 'second@example.test', 'phone' => '2'],
        ]), 409, 'BOOKING_UNAVAILABLE');
    }

    public function testRulesAndUnitPricing(): void
    {
        $package = $this->package();
        $quote = fn (array $w) => $this->api('post', "public/{$this->slug}/offered-packages/{$package['id']}/quote", null, ['start_date' => $this->day(), 'guests' => 40, ...$w]);
        $this->assertApiError($quote(['guests' => 5]), 422);
        $this->assertApiError($quote(['start_date' => date('Y-m-d', strtotime('-2 days'))]), 422);
        $this->assertApiError($quote(['end_date' => $this->day(), 'end_time' => '07:00']), 422);
        $this->assertApiError($this->api('post', "public/{$this->slug}/offered-packages/00000000-0000-7000-8000-000000000000/quote", null, ['start_date' => $this->day(), 'guests' => 40]), 404);

        $nightly = $this->package(['name' => 'Retreat', 'pricing_type' => 'per_night', 'price' => 1200, 'minimum_quantity' => 1, 'components' => [['component_type' => 'service', 'description' => 'Guided hike', 'quantity' => 1]]]);
        $nights = $this->expect($this->api('post', "public/{$this->slug}/offered-packages/{$nightly['id']}/quote", null, [
            'start_date' => $this->day(), 'end_date' => date('Y-m-d', strtotime($this->day() . ' +3 days')), 'guests' => 2,
        ]), 200)['data'];
        $this->assertSame(3, $nights['units']);
        $this->assertSame(3600.0, (float) $nights['total']);

        // A package with nothing to reserve still produces a quotation.
        $request = $this->expect($this->api('post', "public/{$this->slug}/offered-packages/{$nightly['id']}/request", null, [
            'start_date' => $this->day(), 'end_date' => date('Y-m-d', strtotime($this->day() . ' +3 days')), 'guests' => 2,
            'customer' => ['name' => 'Hiker', 'email' => 'hiker@example.test', 'phone' => '3'],
        ]), 201)['data'];
        $this->assertNull($request['booking_number']);
        $this->assertNotNull($request['quotation_number']);

        // Staff cannot link a component to something that does not exist.
        $this->assertApiError($this->api('post', 'booking-packages', $this->t['token'], [
            'name' => 'Broken', 'pricing_type' => 'fixed', 'price' => 10,
            'components' => [['component_type' => 'resource', 'description' => 'Ghost hall', 'reference_id' => '00000000-0000-7000-8000-000000000000']],
        ]), 422);
    }

    private function package(array $overrides = []): array
    {
        return $this->expect($this->api('post', 'booking-packages', $this->t['token'], [
            'name' => 'Conference Day', 'package_type' => 'conference', 'pricing_type' => 'per_person', 'price' => 450, 'minimum_quantity' => 10,
            'is_public' => true, 'active' => true,
            'components' => [
                ['component_type' => 'resource', 'description' => 'Main hall (full day)', 'reference_id' => $this->hall['id'], 'quantity' => 1],
                ['component_type' => 'service', 'description' => 'Tea and lunch', 'quantity' => 1],
            ],
            ...$overrides,
        ]), 201)['data'];
    }

    private function day(): string
    {
        return date('Y-m-d', strtotime('+21 days'));
    }
}
