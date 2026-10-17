<?php

namespace Tests\Feature;

use Tests\Support\Fixtures;
use Tests\Support\TestCase;

final class ReportingTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private array $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('Report Lodge');
        $this->customer = $this->makeCustomer($this->tenant, 'Report Guest', 'guest@report.test');
    }

    public function testAccommodationOccupancyAdrAndRevpar(): void
    {
        $branchId = $this->mainBranchId($this->tenant);
        $type = $this->expect($this->api('post', 'accommodation/room-types', $this->tenant['token'], [
            'branch_id' => $branchId, 'name' => 'Deluxe', 'code' => 'DLX', 'maximum_adults' => 2, 'maximum_children' => 0, 'maximum_occupancy' => 2,
            'base_rate' => 700, 'currency' => 'LSL', 'minimum_stay_nights' => 1, 'publicly_bookable' => true,
        ]), 201)['data'];
        foreach (['101', '102'] as $number) {
            $this->expect($this->api('post', 'accommodation/rooms', $this->tenant['token'], ['branch_id' => $branchId, 'room_type_id' => $type['id'], 'room_number' => $number]), 201);
        }
        $plan = $this->expect($this->api('post', 'accommodation/rate-plans', $this->tenant['token'], ['name' => 'Room only', 'code' => 'RO', 'meal_plan' => 'room_only', 'refundable' => true, 'active' => true]), 201)['data'];
        $from = date('Y-m-d', strtotime('+40 days'));
        $to = date('Y-m-d', strtotime('+49 days')); // 10 nights in the period
        $this->expect($this->api('post', 'accommodation/stays', $this->tenant['token'], [
            'branch_id' => $branchId, 'customer_id' => $this->customer['id'], 'check_in' => $from, 'check_out' => date('Y-m-d', strtotime($from . ' +2 days')),
            'adults' => 1, 'rooms' => [['room_type_id' => $type['id'], 'rate_plan_id' => $plan['id'], 'quantity' => 1, 'adults' => 1, 'children' => 0]],
        ]), 201);

        $report = $this->expect($this->api('get', "reports/accommodation?from={$from}&to={$to}", $this->tenant['token']), 200)['data'];
        $metrics = array_column($report['summary'], 'value', 'label');
        $this->assertSame(20, $metrics['Available room nights']);
        $this->assertSame(2, $metrics['Occupied room nights']);
        $this->assertEquals(10.0, $metrics['Occupancy']);
        $this->assertEquals(1400.0, $metrics['Room revenue']);
        $this->assertEquals(700.0, $metrics['ADR']);
        $this->assertEquals(70.0, $metrics['RevPAR']);
        $this->assertEquals(2.0, $metrics['Average length of stay (nights)']);
    }

    public function testFinanceRevenueExcludesCancelledInvoicesAndCountsCredits(): void
    {
        $issue = function (float $amount): array {
            $draft = $this->expect($this->api('post', 'finance/invoices', $this->tenant['token'], ['customer_id' => $this->customer['id'], 'items' => [['description' => 'Service', 'quantity' => 1, 'unit_price' => $amount]]]), 201)['data'];

            return $this->expect($this->api('post', "finance/invoices/{$draft['id']}/issue", $this->tenant['token']), 200)['data'];
        };
        $paid = $issue(1000);
        $credited = $issue(500);
        $cancelled = $issue(9999);
        $this->expect($this->api('post', "finance/invoices/{$cancelled['id']}/cancel", $this->tenant['token'], ['reason' => 'Raised in error']), 200);
        $this->expect($this->api('post', "finance/invoices/{$credited['id']}/credit-notes", $this->tenant['token'], ['amount' => 200, 'reason' => 'Discount']), 201);
        $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $paid['id'], 'provider' => 'cash', 'amount' => 1000]), 201);
        $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $credited['id'], 'provider' => 'bank_transfer', 'amount' => 100]), 201);

        $report = $this->expect($this->api('get', 'reports/finance', $this->tenant['token']), 200)['data'];
        $metrics = array_column($report['summary'], 'value', 'label');
        $this->assertEquals(1300.0, $metrics['Revenue invoiced']);
        $this->assertEquals(200.0, $metrics['Outstanding balances']);
        $this->assertEquals(1100.0, $metrics['Payments received']);
        $methods = array_column($report['tables'][1]['rows'], 'amount', 'provider');
        $this->assertEquals(['cash' => 1000.0, 'bank transfer' => 100.0], $methods);

        $csv = $this->api('get', 'reports/finance/export?format=csv', $this->tenant['token']);
        $csv->assertStatus(200);
        $body = (string) $csv->response()->getBody();
        $this->assertStringContainsString('"Revenue invoiced",1300.00', $body);
        $this->assertStringContainsString('Payments by method', $body);
        $pdf = $this->api('get', 'reports/finance/export?format=pdf', $this->tenant['token']);
        $this->assertStringStartsWith('%PDF', (string) $pdf->response()->getBody());
    }

    public function testBookingReportAndModuleAwareAvailability(): void
    {
        $resource = $this->makeResource($this->tenant, 'daily', 2000);
        $kept = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 1, 3);
        $dropped = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 1, 5);
        $this->expect($this->api('post', "bookings/{$dropped['id']}/cancel", $this->tenant['token'], ['reason' => 'Changed plans']), 200);
        $from = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+10 days'));

        $report = $this->expect($this->api('get', "reports/bookings?from={$from}&to={$to}", $this->tenant['token']), 200)['data'];
        $metrics = array_column($report['summary'], 'value', 'label');
        $this->assertSame(1, $metrics['Bookings']);
        $this->assertSame(1, $metrics['Cancellations']);
        $this->assertEquals(50.0, $metrics['Cancellation rate']);
        $this->assertEquals(2000.0, $metrics['Average booking value']);
        $this->assertSame($resource['name'], $report['tables'][2]['rows'][0]['name']);
        $this->assertNotEmpty($kept);

        $keys = array_column($this->expect($this->api('get', 'reports', $this->tenant['token']), 200)['data'], 'key');
        $this->assertContains('catering', $keys);
        $this->expect($this->api('post', 'modules/catering/disable', $this->tenant['token']), 200);
        $this->assertNotContains('catering', array_column($this->expect($this->api('get', 'reports', $this->tenant['token']), 200)['data'], 'key'));
        $this->assertApiError($this->api('get', 'reports/catering', $this->tenant['token']), 403, 'MODULE_DISABLED');

        $housekeeper = $this->createUser($this->tenant['tenant'], 'housekeeper', 'hk@report.test');
        $this->assertApiError($this->api('get', 'reports/finance', $housekeeper['token']), 403);
        $this->assertApiError($this->api('get', 'reports/nope', $this->tenant['token']), 404);
        $this->assertApiError($this->api('get', 'reports/bookings?from=2026-01-01&to=2028-01-01', $this->tenant['token']), 422);
    }
}
