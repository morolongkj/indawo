<?php

namespace Tests\Feature;

use App\Modules\Customers\Models\CustomerModel;
use Tests\Support\TestCase;

final class CustomersTest extends TestCase
{
    public function testCustomerCrudAndServerOwnedFields(): void
    {
        $tenant = $this->createTenant('Customer Tenant');
        $other = $this->createTenant('Other Tenant');

        $created = $this->expect($this->api('post', 'customers', $tenant['token'], [
            'tenant_id' => $other['tenant']['id'],
            'customer_number' => 'FORGED',
            'type' => 'company',
            'name' => 'Mpho Molefe',
            'organisation_name' => 'ABC Leadership Institute',
            'email' => 'INFO@ABC.TEST',
            'phone' => '+266 5555 0101',
            'registration_number' => 'REG-2026-01',
            'address' => ['city' => 'Maseru', 'country' => 'LS'],
        ]), 201)['data'];

        $this->assertSame($tenant['tenant']['id'], (new CustomerModel())->forTenant($tenant['tenant']['id'])->find($created['id'])['tenant_id']);
        $this->assertStringStartsWith('CUS-', $created['customer_number']);
        $this->assertSame('info@abc.test', $created['email']);
        $this->assertSame('ABC Leadership Institute', $created['display_name']);

        $list = $this->expect($this->api('get', 'customers?search=Leadership&type=company', $tenant['token']), 200);
        $this->assertSame([$created['id']], array_column($list['data'], 'id'));

        $updated = $this->expect($this->api('put', 'customers/' . $created['id'], $tenant['token'], [
            'phone' => '+266 5555 0202', 'status' => 'inactive',
        ]), 200)['data'];
        $this->assertSame('inactive', $updated['status']);
        $this->assertSame('+266 5555 0202', $updated['phone']);

        $this->expect($this->api('delete', 'customers/' . $created['id'], $tenant['token']), 200);
        $this->assertApiError($this->api('get', 'customers/' . $created['id'], $tenant['token']), 404);
    }

    public function testCustomersAreTenantIsolated(): void
    {
        $a = $this->createTenant('Customer A');
        $b = $this->createTenant('Customer B');
        $customer = $this->expect($this->api('post', 'customers', $a['token'], ['type' => 'individual', 'name' => 'Tenant A Customer']), 201)['data'];

        $this->assertApiError($this->api('get', 'customers/' . $customer['id'], $b['token']), 404);
        $this->assertApiError($this->api('put', 'customers/' . $customer['id'], $b['token'], ['name' => 'Hijacked']), 404);
        $this->assertApiError($this->api('delete', 'customers/' . $customer['id'], $b['token']), 404);
        $this->assertSame([], $this->expect($this->api('get', 'customers', $b['token']), 200)['data']);
    }

    public function testCustomerValidationAndPermissionsAreEnforced(): void
    {
        $tenant = $this->createTenant('Customer Permissions');
        $response = $this->api('post', 'customers', $tenant['token'], ['type' => 'alien', 'name' => 'X']);
        $this->assertApiError($response, 422, 'VALIDATION_FAILED');

        $reception = $this->createUser($tenant['tenant'], 'receptionist', 'desk@customer-permissions.test');
        $customer = $this->expect($this->api('post', 'customers', $reception['token'], ['type' => 'individual', 'name' => 'Walk In']), 201)['data'];
        $this->assertApiError($this->api('put', 'customers/' . $customer['id'], $reception['token'], ['name' => 'Changed']), 403, 'PERMISSION_DENIED');
        $this->assertApiError($this->api('delete', 'customers/' . $customer['id'], $reception['token']), 403, 'PERMISSION_DENIED');
    }
}
