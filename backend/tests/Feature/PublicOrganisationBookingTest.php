<?php

namespace Tests\Feature;

use App\Modules\Customers\Models\CustomerModel;
use Tests\Support\TestCase;

/** Public booking forms accept individuals and organisations (with a contact person). */
final class PublicOrganisationBookingTest extends TestCase
{
    public function testOrganisationBookingCreatesAnOrganisationCustomer(): void
    {
        [$tenant, $resource] = $this->fixture('Org Booking Venue');
        $result = $this->expect($this->api('post', "public/{$tenant['tenant']['slug']}/bookings", null, [
            'customer' => [
                'type' => 'company', 'organisation_name' => 'ABC Leadership Institute', 'registration_number' => 'REG-77', 'tax_number' => 'TIN-42',
                'name' => 'Palesa Mohapi', 'email' => 'events@abc.test', 'phone' => '+266 2231 0000',
            ],
            'items' => [$this->item($resource, 9)],
        ]), 201)['data'];

        $customer = (new CustomerModel())->forTenant($tenant['tenant']['id'])->where('email', 'events@abc.test')->first();
        $this->assertSame('company', $customer['type']);
        $this->assertSame('ABC Leadership Institute', $customer['organisation_name']);
        $this->assertSame('Palesa Mohapi', $customer['name']);
        $this->assertSame('REG-77', $customer['registration_number']);
        $this->assertSame('TIN-42', $customer['tax_number']);

        $booking = $this->expect($this->api('get', 'bookings', $tenant['token']), 200)['data'][0];
        $this->assertSame('Online booking for ABC Leadership Institute', $booking['title']);
        $this->assertSame('ABC Leadership Institute', $booking['customer']['display_name']);
        $this->assertNotEmpty($result['booking_number']);
    }

    public function testExistingIndividualGainsOrganisationDetailsWithoutLosingOwnData(): void
    {
        [$tenant, $resource] = $this->fixture('Org Fill Venue');
        $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'individual', 'name' => 'Thabo M', 'email' => 'thabo@ngo.test', 'tax_number' => 'KEEP-1']), 201);

        $this->expect($this->api('post', "public/{$tenant['tenant']['slug']}/bookings", null, [
            'customer' => ['type' => 'ngo', 'organisation_name' => 'Mountain Aid', 'tax_number' => 'NEW-2', 'name' => 'Thabo Mokoena', 'email' => 'THABO@ngo.test', 'phone' => '5'],
            'items' => [$this->item($resource, 13)],
        ]), 201);

        $customers = (new CustomerModel())->forTenant($tenant['tenant']['id'])->where('email', 'thabo@ngo.test')->findAll();
        $this->assertCount(1, $customers);
        $this->assertSame('ngo', $customers[0]['type']);
        $this->assertSame('Mountain Aid', $customers[0]['organisation_name']);
        $this->assertSame('KEEP-1', $customers[0]['tax_number']);
        $this->assertSame('Thabo M', $customers[0]['name']);
    }

    public function testOrganisationNameIsRequiredForOrganisations(): void
    {
        [$tenant, $resource] = $this->fixture('Org Rules Venue');
        $slug = $tenant['tenant']['slug'];
        $contact = ['name' => 'Someone', 'email' => 'someone@example.test', 'phone' => '1'];

        $this->assertApiError($this->api('post', "public/{$slug}/bookings", null, ['customer' => [...$contact, 'type' => 'government'], 'items' => [$this->item($resource, 9)]]), 422);
        $this->assertApiError($this->api('post', "public/{$slug}/bookings", null, ['customer' => [...$contact, 'type' => 'alien', 'organisation_name' => 'X Corp'], 'items' => [$this->item($resource, 9)]]), 422);
        $this->assertApiError($this->api('post', "public/{$slug}/package-bookings", null, ['customer' => [...$contact, 'type' => 'institution'], 'items' => [$this->item($resource, 9)]]), 422);
        $this->assertSame(0, (new CustomerModel())->forTenant($tenant['tenant']['id'])->countAllResults());
    }

    private function fixture(string $name): array
    {
        $tenant = $this->createTenant($name);
        $branch = $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'][0]['id'];
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === 'hourly'));
        $resource = $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $branch, 'resource_type_id' => $type['id'], 'name' => 'Boardroom', 'code' => 'BRD',
            'booking_mode' => 'hourly', 'price' => 100, 'currency' => 'LSL', 'publicly_bookable' => true,
        ]), 201)['data'];

        return [$tenant, $resource];
    }

    private function item(array $resource, int $hour): array
    {
        $day = date('Y-m-d', strtotime('+9 days'));

        return ['resource_id' => $resource['id'], 'start' => sprintf('%s %02d:00:00', $day, $hour), 'end' => sprintf('%s %02d:00:00', $day, $hour + 1)];
    }
}
