<?php

namespace Tests\Support;

/**
 * Reusable API-level fixtures (resources, customers, bookings) for the
 * business-module suites. Everything is created through the public API so
 * tests exercise the same validation as real clients.
 */
trait Fixtures
{
    protected function mainBranchId(array $tenant): string
    {
        return $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'][0]['id'];
    }

    protected function makeCustomer(array $tenant, string $name = 'ABC Leadership Institute', ?string $email = null): array
    {
        return $this->expect($this->api('post', 'customers', $tenant['token'], [
            'type' => 'company', 'name' => $name . ' Contact', 'organisation_name' => $name,
            'email' => $email ?? strtolower(preg_replace('/[^a-z]+/i', '', $name)) . '@example.test',
        ]), 201)['data'];
    }

    protected function makeResource(array $tenant, string $mode, float $price, int $quantity = 1, array $extra = []): array
    {
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($type) => $type['default_booking_mode'] === $mode));

        $response = $this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $this->mainBranchId($tenant), 'resource_type_id' => $type['id'], 'name' => ucfirst($mode) . ' Hall ' . substr(uniqid(), -4),
            'code' => 'R-' . strtoupper(substr(uniqid(), -6)), 'booking_mode' => $mode, 'quantity' => $quantity,
            'price' => $price, 'currency' => 'LSL', 'check_in_time' => '14:00', 'check_out_time' => '10:00',
            'publicly_bookable' => true, ...$extra,
        ]);
        $this->assertSame(201, $response->response()->getStatusCode(), (string) $response->response()->getBody());

        return $this->json($response)['data'];
    }

    /** A submitted (pending) booking for one daily resource over $days days. */
    protected function makeBooking(array $tenant, string $customerId, string $resourceId, int $days = 2, int $offsetDays = 20, bool $submit = true): array
    {
        $start = date('Y-m-d 08:00:00', strtotime("+{$offsetDays} days"));
        $end = date('Y-m-d 17:00:00', strtotime('+' . ($offsetDays + $days - 1) . ' days'));
        $booking = $this->expect($this->api('post', 'bookings', $tenant['token'], [
            'customer_id' => $customerId, 'title' => 'Leadership Conference 2026', 'attendee_count' => 100,
            'items' => [['resource_id' => $resourceId, 'start' => $start, 'end' => $end, 'quantity' => 1]],
        ]), 201)['data'];

        return $submit ? $this->expect($this->api('post', "bookings/{$booking['id']}/submit", $tenant['token']), 200)['data'] : $booking;
    }

    protected function financeSettings(array $tenant, array $settings): array
    {
        return $this->expect($this->api('put', 'finance/settings', $tenant['token'], $settings), 200)['data'];
    }
}
