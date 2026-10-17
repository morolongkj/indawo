<?php

namespace Tests\Feature;

use App\Modules\Branches\Models\BranchModel;
use App\Modules\Resources\Availability\Occupancy;
use App\Modules\Resources\Availability\RecurrenceRule;
use Tests\Support\Modules\FakeOccupancyProvider;
use Tests\Support\TestCase;

/**
 * Availability engine: closures, buffers, durations, operating hours,
 * quantity, night stays, recurrence, slots, calendar and pricing.
 *
 * 2030-06-03 is a Monday.
 *
 * @internal
 */
final class AvailabilityTest extends TestCase
{
    protected bool $withFixtureModules = true;

    private array $t;
    private string $branch;
    private string $otherBranch;
    private array $types;

    protected function setUp(): void
    {
        parent::setUp();
        FakeOccupancyProvider::$occupancies = [];
        $this->t           = $this->createTenant('Avail Lodge');
        $this->branch      = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new BranchModel())->where('is_main', 1)->first()['id']);
        $this->otherBranch = $this->expect($this->api('post', 'branches', $this->t['token'], ['name' => 'Roma', 'code' => 'ROM']), 201)['data']['id'];
        $this->types       = array_column($this->expect($this->api('get', 'resource-types', $this->t['token']), 200)['data'], 'id', 'slug');
    }

    protected function tearDown(): void
    {
        FakeOccupancyProvider::$occupancies = [];
        parent::tearDown();
    }

    private function resource(string $type, array $data): array
    {
        static $n = 0;
        $n++;

        return $this->expect($this->api('post', 'resources', $this->t['token'], [
            'branch_id' => $this->branch, 'resource_type_id' => $this->types[$type], 'name' => "Resource {$n}", 'code' => "R{$n}", ...$data,
        ]), 201)['data'];
    }

    private function check(string $resourceId, string $start, string $end, int $quantity = 1): array
    {
        return $this->expect($this->api('post', 'availability/check', $this->t['token'], [
            'resource_id' => $resourceId, 'start' => $start, 'end' => $end, 'quantity' => $quantity,
        ]), 200)['data'];
    }

    private function codes(array $result): array
    {
        return array_column($result['reasons'], 'code');
    }

    private function occupy(string $resourceId, string $start, string $end, int $qty = 1, string $ref = 'B1'): void
    {
        FakeOccupancyProvider::$occupancies[] = new Occupancy($resourceId, $start, $end, $qty, 'booking', $ref, 'Booking ' . $ref, 'confirmed');
    }

    public function testFreeHourlyResourceIsAvailable(): void
    {
        $hall   = $this->resource('conference-hall', ['price' => 850]);
        $result = $this->check($hall['id'], '2030-06-03 09:00', '2030-06-03 12:00');

        $this->assertTrue($result['available']);
        $this->assertSame(180, $result['window']['units']);
    }

    public function testResourceClosureBlocksOnlyOverlappingTimes(): void
    {
        $hall = $this->resource('conference-hall', []);
        $this->api('post', 'resource-closures', $this->t['token'], [
            'resource_id' => $hall['id'], 'type' => 'maintenance', 'title' => 'Painting', 'starts_at' => '2030-06-03 08:00', 'ends_at' => '2030-06-03 12:00',
        ])->assertStatus(201);

        $blocked = $this->check($hall['id'], '2030-06-03 11:00', '2030-06-03 13:00');
        $this->assertSame(['CLOSED'], $this->codes($blocked));
        $this->assertSame('maintenance', $blocked['conflicts'][0]['status']);

        $this->assertTrue($this->check($hall['id'], '2030-06-03 12:00', '2030-06-03 14:00')['available']);
    }

    public function testBranchAndOrganisationBlackoutsApplyToTheirResources(): void
    {
        $here  = $this->resource('meeting-room', []);
        $there = $this->resource('meeting-room', ['branch_id' => $this->otherBranch]);

        $this->api('post', 'resource-closures', $this->t['token'], [
            'branch_id' => $this->branch, 'title' => 'Branch event', 'starts_at' => '2030-06-04', 'ends_at' => '2030-06-04',
        ])->assertStatus(201);

        $this->assertFalse($this->check($here['id'], '2030-06-04 10:00', '2030-06-04 11:00')['available']);
        $this->assertTrue($this->check($there['id'], '2030-06-04 10:00', '2030-06-04 11:00')['available']);

        $this->api('post', 'resource-closures', $this->t['token'], [
            'title' => 'Public holiday', 'starts_at' => '2030-06-05', 'ends_at' => '2030-06-05',
        ])->assertStatus(201);
        $this->assertFalse($this->check($there['id'], '2030-06-05 10:00', '2030-06-05 11:00')['available']);
    }

    public function testBuffersSeparateBookings(): void
    {
        $hall = $this->resource('conference-hall', ['buffer_before' => 60, 'buffer_after' => 60]);
        $this->occupy($hall['id'], '2030-06-03 10:00:00', '2030-06-03 12:00:00');

        // Needs 60 min clean-up after the existing booking + 60 min set-up before the new one.
        $this->assertSame(['UNAVAILABLE'], $this->codes($this->check($hall['id'], '2030-06-03 13:30', '2030-06-03 15:00')));
        $this->assertTrue($this->check($hall['id'], '2030-06-03 14:00', '2030-06-03 15:00')['available']);
        $this->assertFalse($this->check($hall['id'], '2030-06-03 07:00', '2030-06-03 09:30')['available']);
        $this->assertTrue($this->check($hall['id'], '2030-06-03 06:00', '2030-06-03 08:00')['available']);
    }

    public function testBookingBeingEditedDoesNotConflictWithItself(): void
    {
        $room = $this->resource('meeting-room', []);
        $this->occupy($room['id'], '2030-06-03 10:00:00', '2030-06-03 12:00:00', 1, 'B42');

        $service = new \App\Modules\Resources\Services\AvailabilityService(service('tenantContext'), service('moduleService'));
        $result  = service('tenantContext')->runAs($this->t['tenant'], static fn () => $service->check($room['id'], '2030-06-03 10:30', '2030-06-03 12:30', 1, ['ignore_reference' => 'B42']));
        $this->assertTrue($result->isAvailable());
    }

    public function testMinimumAndMaximumDuration(): void
    {
        $hall = $this->resource('conference-hall', ['minimum_duration' => 120, 'maximum_duration' => 480]);

        $this->assertSame(['BELOW_MINIMUM_DURATION'], $this->codes($this->check($hall['id'], '2030-06-03 09:00', '2030-06-03 10:00')));
        $this->assertSame(['ABOVE_MAXIMUM_DURATION'], $this->codes($this->check($hall['id'], '2030-06-03 08:00', '2030-06-03 18:00')));
        $this->assertTrue($this->check($hall['id'], '2030-06-03 09:00', '2030-06-03 11:00')['available']);
    }

    public function testOperatingHoursAndClosedDays(): void
    {
        $room = $this->resource('meeting-room', ['operating_hours' => [
            'mon' => ['open' => '08:00', 'close' => '17:00'], 'sun' => null,
        ]]);

        $this->assertSame(['OUTSIDE_OPERATING_HOURS'], $this->codes($this->check($room['id'], '2030-06-03 16:00', '2030-06-03 18:00')));
        $this->assertSame(['CLOSED_DAY'], $this->codes($this->check($room['id'], '2030-06-09 10:00', '2030-06-09 11:00')));
        $this->assertTrue($this->check($room['id'], '2030-06-03 08:00', '2030-06-03 17:00')['available']);
        // Days not listed are open all day.
        $this->assertTrue($this->check($room['id'], '2030-06-04 06:00', '2030-06-04 22:00')['available']);
    }

    public function testQuantityResourcesTrackUnits(): void
    {
        $pa = $this->resource('equipment', ['booking_mode' => 'quantity', 'quantity' => 3]);
        $this->occupy($pa['id'], '2030-06-03 08:00:00', '2030-06-03 18:00:00', 2);

        $one = $this->check($pa['id'], '2030-06-03 09:00', '2030-06-03 12:00', 1);
        $this->assertTrue($one['available']);
        $this->assertSame(1, $one['remaining']);
        $this->assertFalse($this->check($pa['id'], '2030-06-03 09:00', '2030-06-03 12:00', 2)['available']);
        $this->assertSame(['QUANTITY_EXCEEDS_CAPACITY'], $this->codes($this->check($pa['id'], '2030-06-04 09:00', '2030-06-04 12:00', 4)));

        // A partial closure withdraws units.
        $this->api('post', 'resource-closures', $this->t['token'], [
            'resource_id' => $pa['id'], 'type' => 'maintenance', 'title' => 'One unit in repair', 'quantity' => 1,
            'starts_at' => '2030-06-03 00:00', 'ends_at' => '2030-06-04 00:00',
        ])->assertStatus(201);
        $this->assertFalse($this->check($pa['id'], '2030-06-03 09:00', '2030-06-03 12:00', 1)['available']);
    }

    public function testNonOverlappingQuantityBookingsDoNotAddUp(): void
    {
        $pa = $this->resource('equipment', ['booking_mode' => 'quantity', 'quantity' => 2]);
        $this->occupy($pa['id'], '2030-06-03 08:00:00', '2030-06-03 10:00:00', 2, 'A');
        $this->occupy($pa['id'], '2030-06-03 10:00:00', '2030-06-03 12:00:00', 2, 'B');

        // Peak is 2 at any instant (back-to-back), so a later slot is free.
        $this->assertTrue($this->check($pa['id'], '2030-06-03 12:00', '2030-06-03 13:00', 2)['available']);
        $this->assertFalse($this->check($pa['id'], '2030-06-03 09:00', '2030-06-03 11:00', 1)['available']);
    }

    public function testNightStaysUseCheckInAndCheckOutTimes(): void
    {
        $room = $this->resource('guest-room', ['check_in_time' => '14:00', 'check_out_time' => '10:00', 'price' => 950]);
        $this->assertSame('nightly', $room['booking_mode']);

        $stay = $this->check($room['id'], '2030-10-20', '2030-10-23');
        $this->assertSame(3, $stay['window']['units']);
        $this->assertSame('night', $stay['window']['unit']);
        $this->assertSame('2030-10-20 14:00:00', $stay['window']['start']);
        $this->assertSame('2030-10-23 10:00:00', $stay['window']['end']);

        $this->occupy($room['id'], '2030-10-20 14:00:00', '2030-10-23 10:00:00');
        // Same-day turnover: arriving on the departure day is fine.
        $this->assertTrue($this->check($room['id'], '2030-10-23', '2030-10-25')['available']);
        $this->assertFalse($this->check($room['id'], '2030-10-22', '2030-10-24')['available']);

        $this->assertApiError($this->api('post', 'availability/check', $this->t['token'], [
            'resource_id' => $room['id'], 'start' => '2030-10-23', 'end' => '2030-10-23',
        ]), 422);
    }

    public function testDailyResourcesBookWholeDays(): void
    {
        $kitchen = $this->resource('kitchen', ['price' => 1500]);
        $result  = $this->check($kitchen['id'], '2030-06-03', '2030-06-04');

        $this->assertSame(2, $result['window']['units']);
        $this->assertSame('2030-06-05 00:00:00', $result['window']['end']);
    }

    public function testMaintenanceStatusAndPastRequests(): void
    {
        $room = $this->resource('meeting-room', ['status' => 'maintenance']);
        $this->assertContains('RESOURCE_UNDER_MAINTENANCE', $this->codes($this->check($room['id'], '2030-06-03 09:00', '2030-06-03 10:00')));

        $ok = $this->resource('meeting-room', []);
        $this->assertContains('IN_PAST', $this->codes($this->check($ok['id'], '2020-01-01 09:00', '2020-01-01 10:00')));
    }

    public function testRecurringSeries(): void
    {
        $room = $this->resource('meeting-room', []);
        $this->api('post', 'resource-closures', $this->t['token'], [
            'resource_id' => $room['id'], 'title' => 'Blocked', 'starts_at' => '2030-06-12 00:00', 'ends_at' => '2030-06-13 00:00',
        ])->assertStatus(201);

        $data = $this->expect($this->api('post', 'availability/series', $this->t['token'], [
            'resource_id' => $room['id'], 'start' => '2030-06-03 09:00', 'end' => '2030-06-03 10:00',
            'recurrence' => ['frequency' => 'weekly', 'by_weekday' => [1, 3], 'count' => 6],
        ]), 200)['data'];

        $this->assertCount(6, $data['occurrences']);
        $this->assertFalse($data['all_available']);
        $this->assertSame(5, $data['available_count']);
        $this->assertSame(
            ['2030-06-03', '2030-06-05', '2030-06-10', '2030-06-12', '2030-06-17', '2030-06-19'],
            array_map(static fn ($o) => substr($o['window']['start'], 0, 10), $data['occurrences']),
        );
    }

    public function testRecurrenceExpansionRules(): void
    {
        $daily = (new RecurrenceRule('daily', 2, [], null, '2030-06-09'))->expand('2030-06-03 09:00', '2030-06-03 10:00');
        $this->assertSame(['2030-06-03 09:00:00', '2030-06-05 09:00:00', '2030-06-07 09:00:00', '2030-06-09 09:00:00'], array_column($daily, 'start'));

        $monthly = (new RecurrenceRule('monthly', 1, [], 3))->expand('2030-06-03 18:00', '2030-06-03 20:00');
        $this->assertSame('2030-08-03 20:00:00', $monthly[2]['end']);
    }

    public function testSlots(): void
    {
        $room = $this->resource('meeting-room', ['operating_hours' => ['mon' => ['open' => '08:00', 'close' => '12:00']]]);
        $this->occupy($room['id'], '2030-06-03 09:00:00', '2030-06-03 10:00:00');

        $slots = $this->expect($this->api('get', "availability/slots?resource_id={$room['id']}&date=2030-06-03&duration=60&step=60", $this->t['token']), 200)['data'];
        $this->assertSame(['2030-06-03 08:00:00', '2030-06-03 10:00:00', '2030-06-03 11:00:00'], array_column($slots, 'start'));
    }

    public function testCalendarFeedIsBranchScoped(): void
    {
        $here  = $this->resource('meeting-room', []);
        $there = $this->resource('meeting-room', ['branch_id' => $this->otherBranch]);
        $this->occupy($here['id'], '2030-06-03 09:00:00', '2030-06-03 10:00:00');
        $this->api('post', 'resource-closures', $this->t['token'], [
            'resource_id' => $there['id'], 'title' => 'Repairs', 'starts_at' => '2030-06-04 09:00', 'ends_at' => '2030-06-04 10:00',
        ]);

        $all = $this->expect($this->api('get', 'resource-calendar?from=2030-06-03&to=2030-06-09', $this->t['token']), 200)['data'];
        $this->assertCount(2, $all['resources']);
        $this->assertEqualsCanonicalizing(['booking', 'closure'], array_column($all['events'], 'source'));

        $manager = $this->createUser($this->t['tenant'], 'branch_manager', 'mgr@avail.test', [$this->otherBranch]);
        $scoped  = $this->expect($this->api('get', 'resource-calendar?from=2030-06-03&to=2030-06-09', $manager['token']), 200)['data'];
        $this->assertSame([$there['id']], array_column($scoped['resources'], 'id'));
        $this->assertSame(['closure'], array_column($scoped['events'], 'source'));

        $this->assertApiError($this->api('get', 'resource-calendar?from=2030-01-01&to=2030-06-01', $this->t['token']), 422);
    }

    public function testPricingQuotesWithWeekendAndSeasonalRules(): void
    {
        $hall = $this->resource('conference-hall', ['price' => 850, 'deposit' => 1000]);
        $this->api('post', "resources/{$hall['id']}/price-rules", $this->t['token'], [
            'name' => 'Weekend', 'rule_type' => 'percentage', 'value' => 20, 'days_of_week' => [6, 7], 'priority' => 10,
        ])->assertStatus(201);
        $this->api('post', "resources/{$hall['id']}/price-rules", $this->t['token'], [
            'name' => 'June special', 'rule_type' => 'override', 'value' => 500, 'starts_on' => '2030-06-01', 'ends_on' => '2030-06-07', 'priority' => 20,
        ])->assertStatus(201);

        $quote = fn (string $s, string $e) => $this->expect($this->api('post', 'pricing/quote', $this->t['token'], ['resource_id' => $hall['id'], 'start' => $s, 'end' => $e]), 200)['data'];

        $monday = $quote('2030-06-03 09:00', '2030-06-03 12:00');           // June special wins (priority 20)
        $this->assertEquals(1500.0, $monday['subtotal']);
        $this->assertSame('June special', $monday['lines'][0]['rule']);

        $saturday = $quote('2030-06-15 09:00', '2030-06-15 11:30');         // weekend +20%
        $this->assertEquals(2550.0, $saturday['subtotal']);                 // 2.5h × 1020
        $this->assertEquals(1000.0, $saturday['deposit']);

        $weekday = $quote('2030-06-11 09:00', '2030-06-11 10:00');
        $this->assertEquals(850.0, $weekday['subtotal']);
        $this->assertNull($weekday['lines'][0]['rule']);
    }

    public function testNightlyAndQuantityPricing(): void
    {
        $room   = $this->resource('guest-room', ['price' => 950]);
        $nights = $this->expect($this->api('post', 'pricing/quote', $this->t['token'], ['resource_id' => $room['id'], 'start' => '2030-10-20', 'end' => '2030-10-23']), 200)['data'];
        $this->assertEquals(2850.0, $nights['subtotal']);
        $this->assertCount(3, $nights['lines']);

        $chairs = $this->resource('equipment', ['booking_mode' => 'quantity', 'quantity' => 300, 'price' => 5]);
        $quote  = $this->expect($this->api('post', 'pricing/quote', $this->t['token'], [
            'resource_id' => $chairs['id'], 'start' => '2030-11-20 08:00', 'end' => '2030-11-22 18:00', 'quantity' => 300,
        ]), 200)['data'];
        $this->assertEquals(4500.0, $quote['subtotal']); // 300 × 5 × 3 days
    }

    public function testWithLockRunsCallbackInATransaction(): void
    {
        $room    = $this->resource('meeting-room', []);
        $service = new \App\Modules\Resources\Services\AvailabilityService(service('tenantContext'), service('moduleService'));

        $value = service('tenantContext')->runAs($this->t['tenant'], static fn () => $service->withLock([$room['id']], static fn () => 'locked'));
        $this->assertSame('locked', $value);
    }
}
