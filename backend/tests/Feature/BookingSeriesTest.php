<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

final class BookingSeriesTest extends TestCase
{
    public function testSeriesRequiresTheRecurringBookingsFeature(): void
    {
        $tenant = $this->createTenant('Series Disabled');
        $fixture = $this->fixture($tenant);
        service('featureService')->set($tenant['tenant']['id'], 'recurring_bookings', false);

        $this->assertApiError($this->api('post', 'booking-series/preview', $tenant['token'], $this->payload($fixture, 3)), 403, 'FEATURE_DISABLED');
    }

    public function testWeeklySeriesCreatesOneSubmittedBookingPerOccurrence(): void
    {
        $tenant = $this->createTenant('Series Weekly');
        $fixture = $this->fixture($tenant);

        $preview = $this->expect($this->api('post', 'booking-series/preview', $tenant['token'], $this->payload($fixture, 4)), 200)['data'];
        $this->assertSame(4, $preview['occurrence_count']);
        $this->assertSame(4, $preview['available_count']);
        $this->assertSame('09:00:00', substr($preview['occurrences'][3]['start'], 11));
        $this->assertSame(
            date('Y-m-d', strtotime($this->day() . ' +21 days')),
            substr($preview['occurrences'][3]['start'], 0, 10),
        );

        $series = $this->expect($this->api('post', 'booking-series', $tenant['token'], [...$this->payload($fixture, 4), 'submit' => true]), 201)['data'];
        $this->assertSame('active', $series['status']);
        $this->assertSame(4, $series['booking_count']);
        $this->assertSame(400.0, (float) $series['total']);
        $this->assertSame([1, 2, 3, 4], array_column($series['bookings'], 'series_index'));
        $this->assertSame(['pending'], array_values(array_unique(array_column($series['bookings'], 'status'))));

        $listed = $this->expect($this->api('get', "bookings?series_id={$series['id']}", $tenant['token']), 200)['data'];
        $this->assertCount(4, $listed);
        $this->assertSame($series['id'], $listed[0]['series_id']);

        // Occurrences are now held: a second series on the same slots clashes.
        $this->assertApiError($this->api('post', 'booking-series', $tenant['token'], $this->payload($fixture, 2)), 409, 'SERIES_UNAVAILABLE');
    }

    public function testClashingOccurrencesCanBeSkipped(): void
    {
        $tenant = $this->createTenant('Series Skip');
        $fixture = $this->fixture($tenant);
        $week2 = date('Y-m-d', strtotime($this->day() . ' +7 days'));
        $blocker = $this->expect($this->api('post', 'bookings', $tenant['token'], [
            'customer_id' => $fixture['customer_id'], 'branch_id' => $fixture['branch_id'], 'title' => 'One-off',
            'items' => [['resource_id' => $fixture['resource_id'], 'start' => "{$week2} 09:30:00", 'end' => "{$week2} 10:30:00"]],
        ]), 201)['data'];
        $this->expect($this->api('post', "bookings/{$blocker['id']}/submit", $tenant['token']), 200);

        $preview = $this->expect($this->api('post', 'booking-series/preview', $tenant['token'], $this->payload($fixture, 3)), 200)['data'];
        $this->assertSame(2, $preview['available_count']);
        $this->assertFalse($preview['occurrences'][1]['available']);

        $series = $this->expect($this->api('post', 'booking-series', $tenant['token'], [...$this->payload($fixture, 3), 'skip_unavailable' => true, 'submit' => true]), 201)['data'];
        $this->assertSame(2, $series['booking_count']);
        $this->assertSame([1, 3], array_column($series['bookings'], 'series_index'));
        $this->assertSame(2, $series['skipped'][0]['index']);
    }

    public function testCancellingFromADateKeepsEarlierOccurrences(): void
    {
        $tenant = $this->createTenant('Series Cancel');
        $fixture = $this->fixture($tenant);
        $series = $this->expect($this->api('post', 'booking-series', $tenant['token'], [...$this->payload($fixture, 4), 'submit' => true]), 201)['data'];
        $from = date('Y-m-d', strtotime($this->day() . ' +14 days'));

        $partial = $this->expect($this->api('post', "booking-series/{$series['id']}/cancel", $tenant['token'], ['reason' => 'Term ends early', 'from' => $from]), 200)['data'];
        $this->assertSame('active', $partial['status']);
        $this->assertSame(['pending', 'pending', 'cancelled', 'cancelled'], array_column($partial['bookings'], 'status'));

        $all = $this->expect($this->api('post', "booking-series/{$series['id']}/cancel", $tenant['token'], ['reason' => 'Programme closed']), 200)['data'];
        $this->assertSame('cancelled', $all['status']);
        $this->assertSame(0, $all['open_count']);
    }

    public function testSeriesAreTenantIsolated(): void
    {
        $a = $this->createTenant('Series Tenant A');
        $b = $this->createTenant('Series Tenant B');
        $series = $this->expect($this->api('post', 'booking-series', $a['token'], $this->payload($this->fixture($a), 2)), 201)['data'];

        $this->assertApiError($this->api('get', "booking-series/{$series['id']}", $b['token']), 404);
        $this->assertApiError($this->api('post', "booking-series/{$series['id']}/cancel", $b['token'], ['reason' => 'Nope']), 404);
        $this->assertSame([], $this->expect($this->api('get', 'booking-series', $b['token']), 200)['data']);
    }

    private function payload(array $fixture, int $count): array
    {
        return [
            'customer_id' => $fixture['customer_id'], 'branch_id' => $fixture['branch_id'], 'title' => 'Weekly board meeting',
            'items' => [['resource_id' => $fixture['resource_id'], 'start' => $this->day() . ' 09:00:00', 'end' => $this->day() . ' 10:00:00']],
            'recurrence' => ['frequency' => 'weekly', 'interval' => 1, 'count' => $count],
        ];
    }

    private function day(): string
    {
        return date('Y-m-d', strtotime('+10 days'));
    }

    private function fixture(array $tenant): array
    {
        service('featureService')->set($tenant['tenant']['id'], 'recurring_bookings', true);
        $branches = $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'];
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($type) => $type['default_booking_mode'] === 'hourly'));
        $customer = $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'individual', 'name' => 'Series Contact']), 201)['data'];
        $resource = $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $branches[0]['id'], 'resource_type_id' => $type['id'], 'name' => 'Boardroom', 'code' => 'BRD',
            'booking_mode' => 'hourly', 'price' => 100, 'currency' => 'LSL',
        ]), 201)['data'];

        return ['branch_id' => $branches[0]['id'], 'customer_id' => $customer['id'], 'resource_id' => $resource['id']];
    }
}
