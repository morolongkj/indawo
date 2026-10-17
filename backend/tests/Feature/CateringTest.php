<?php

namespace Tests\Feature;

use Tests\Support\Fixtures;
use Tests\Support\TestCase;

final class CateringTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private array $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('Catering Venue');
        $this->customer = $this->makeCustomer($this->tenant);
    }

    public function testPricingModesAreServerComputed(): void
    {
        $perPerson = $this->package('Conference lunch', 'lunch', 'per_person', 180, 10);
        $fixed = $this->package('Wedding cake', 'custom', 'fixed', 2500);
        $perDay = $this->package('Coffee station', 'morning_tea', 'per_day', 1200);
        $date = date('Y-m-d', strtotime('+20 days'));

        $order = $this->expect($this->api('post', 'catering/orders', $this->tenant['token'], [
            'customer_id' => $this->customer['id'], 'guest_count' => 100,
            'items' => [
                ['meal_package_id' => $perPerson['id'], 'service_date' => $date, 'service_time' => '13:00', 'quantity' => 100, 'unit_price' => 1],
                ['meal_package_id' => $fixed['id'], 'service_date' => $date, 'quantity' => 250],
                ['meal_package_id' => $perDay['id'], 'service_date' => $date, 'quantity' => 100, 'days' => 3],
                ['description' => 'Late-night snacks', 'meal_type' => 'custom', 'pricing_type' => 'custom', 'unit_price' => 45, 'quantity' => 40, 'service_date' => $date],
            ],
            'dietary_requirements' => [['requirement' => 'vegetarian', 'quantity' => 12], ['requirement' => 'allergy', 'quantity' => 1, 'notes' => 'Peanuts']],
        ]), 201)['data'];

        $totals = array_map(static fn ($i) => number_format((float) $i['total'], 2, '.', ''), $order['items']);
        sort($totals);
        $this->assertSame(['1800.00', '2500.00', '3600.00', '18000.00'], $totals);
        $this->assertSame(25900.0, (float) $order['total']);
        $this->assertStringStartsWith('CAT-', $order['order_number']);
        $this->assertCount(2, $order['dietary_requirements']);

        $this->assertApiError($this->api('post', 'catering/orders', $this->tenant['token'], [
            'customer_id' => $this->customer['id'], 'items' => [['meal_package_id' => $perPerson['id'], 'service_date' => $date, 'quantity' => 5]],
        ]), 422);
    }

    public function testConfirmedCateringFlowsIntoBookingInvoice(): void
    {
        $lunch = $this->package('Conference lunch', 'lunch', 'per_person', 180);
        $resource = $this->makeResource($this->tenant, 'daily', 5000);
        $booking = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 1);
        $order = $this->expect($this->api('post', 'catering/orders', $this->tenant['token'], [
            'booking_id' => $booking['id'],
            'items' => [['meal_package_id' => $lunch['id'], 'service_date' => substr($booking['starts_at'], 0, 10), 'service_time' => '13:00', 'quantity' => 100]],
        ]), 201)['data'];
        $this->assertSame($this->customer['id'], $order['customer_id']);

        // Draft catering is not billed.
        $quote = $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], ['booking_id' => $booking['id']]), 201)['data'];
        $this->assertSame(5000.0, (float) $quote['total']);

        $this->expect($this->api('post', "catering/orders/{$order['id']}/confirm", $this->tenant['token']), 200);
        $this->assertApiError($this->api('put', "catering/orders/{$order['id']}", $this->tenant['token'], ['notes' => 'x']), 409, 'CATERING_NOT_EDITABLE');
        $invoice = $this->expect($this->api('post', "finance/invoices/from-booking/{$booking['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame(23000.0, (float) $invoice['total']);
        $catering = current(array_filter($invoice['items'], static fn ($i) => $i['item_type'] === 'catering'));
        $this->assertSame(100.0, (float) $catering['quantity']);
        $this->assertSame(180.0, (float) $catering['unit_price']);
        $this->assertSame(18000.0, (float) $catering['total']);
    }

    public function testKitchenScheduleFiltersAndItemProgress(): void
    {
        $breakfast = $this->package('Full breakfast', 'breakfast', 'per_person', 120);
        $lunch = $this->package('Lunch buffet', 'lunch', 'per_person', 180);
        $date = date('Y-m-d', strtotime('+3 days'));
        $order = $this->expect($this->api('post', 'catering/orders', $this->tenant['token'], [
            'customer_id' => $this->customer['id'], 'title' => 'Leadership Conference',
            'items' => [
                ['meal_package_id' => $lunch['id'], 'service_date' => $date, 'service_time' => '13:00', 'quantity' => 100],
                ['meal_package_id' => $breakfast['id'], 'service_date' => $date, 'service_time' => '07:30', 'quantity' => 60],
            ],
            'dietary_requirements' => [['requirement' => 'halal', 'quantity' => 8]],
        ]), 201)['data'];
        $this->assertSame([], $this->expect($this->api('get', "catering/kitchen?date={$date}", $this->tenant['token']), 200)['data']['items']);

        $this->expect($this->api('post', "catering/orders/{$order['id']}/confirm", $this->tenant['token']), 200);
        $kitchen = $this->expect($this->api('get', "catering/kitchen?date={$date}", $this->tenant['token']), 200)['data'];
        $this->assertSame(['breakfast', 'lunch'], array_column($kitchen['items'], 'meal_type'));
        $this->assertSame(['breakfast' => 60, 'lunch' => 100], $kitchen['totals']);
        $this->assertSame('halal', $kitchen['items'][0]['dietary'][0]['requirement']);
        $this->assertCount(1, $this->expect($this->api('get', "catering/kitchen?date={$date}&meal_type=lunch", $this->tenant['token']), 200)['data']['items']);

        $kitchenUser = $this->createUser($this->tenant['tenant'], 'kitchen_manager', 'chef@catering.test');
        foreach ($kitchen['items'] as $item) {
            $this->expect($this->api('put', "catering/kitchen/items/{$item['id']}", $kitchenUser['token'], ['status' => 'served']), 200);
        }
        $this->assertSame('completed', $this->expect($this->api('get', "catering/orders/{$order['id']}", $this->tenant['token']), 200)['data']['status']);
        $receptionist = $this->createUser($this->tenant['tenant'], 'receptionist', 'desk@catering.test');
        $this->assertApiError($this->api('get', "catering/kitchen?date={$date}", $receptionist['token']), 403);
    }

    public function testPackagePricesOverrideClientValuesOnQuotations(): void
    {
        $package = $this->expect($this->api('post', 'booking-packages', $this->tenant['token'], [
            'name' => 'Conference Package', 'package_type' => 'conference', 'pricing_type' => 'per_person', 'price' => 450, 'minimum_quantity' => 20,
            'components' => [
                ['component_type' => 'resource', 'description' => 'Main hall (full day)'],
                ['component_type' => 'meal_package', 'description' => 'Tea and lunch'],
                ['component_type' => 'equipment', 'description' => 'Projector and PA'],
            ],
        ]), 201)['data'];
        $this->assertCount(3, $package['components']);

        $quote = $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], [
            'customer_id' => $this->customer['id'],
            'items' => [['item_type' => 'package', 'reference_id' => $package['id'], 'description' => 'x', 'quantity' => 100, 'unit_price' => 1]],
        ]), 201)['data'];
        $this->assertSame(45000.0, (float) $quote['total']);
        $this->assertStringContainsString('Projector and PA', $quote['items'][0]['detail']);

        $this->assertApiError($this->api('post', 'finance/quotations', $this->tenant['token'], [
            'customer_id' => $this->customer['id'], 'items' => [['item_type' => 'package', 'reference_id' => $package['id'], 'description' => 'x', 'quantity' => 5, 'unit_price' => 1]],
        ]), 422);
    }

    public function testCateringModuleCanBeDisabledWithoutAffectingBookings(): void
    {
        $resource = $this->makeResource($this->tenant, 'daily', 1000);
        $this->api('post', 'modules/catering/disable', $this->tenant['token'])->assertStatus(200);
        $this->assertApiError($this->api('get', 'catering/orders', $this->tenant['token']), 403, 'MODULE_DISABLED');
        $booking = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 1);
        $this->assertSame(1000.0, (float) $this->expect($this->api('post', "finance/invoices/from-booking/{$booking['id']}", $this->tenant['token']), 200)['data']['total']);
    }

    private function package(string $name, string $mealType, string $pricing, float $price, int $minimum = 1): array
    {
        return $this->expect($this->api('post', 'catering/packages', $this->tenant['token'], [
            'name' => $name, 'meal_type' => $mealType, 'pricing_type' => $pricing, 'price' => $price, 'minimum_quantity' => $minimum,
        ]), 200)['data'];
    }
}
