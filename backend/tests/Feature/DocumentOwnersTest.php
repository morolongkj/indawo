<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

final class DocumentOwnersTest extends TestCase
{
    public function testRecordPickerSearchesTheTenantsOwnRecords(): void
    {
        $tenant = $this->createTenant('Doc Owners');
        $other = $this->createTenant('Doc Owners Other');
        $customer = $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'company', 'name' => 'Palesa', 'organisation_name' => 'Maluti Events Co', 'email' => 'palesa@maluti.test']), 201)['data'];
        $this->expect($this->api('post', 'customers', $other['token'], ['type' => 'company', 'name' => 'Other', 'organisation_name' => 'Maluti Imposter']), 201);

        $found = $this->expect($this->api('get', 'documents/owners?owner_type=customer&search=Maluti', $tenant['token']), 200)['data'];
        $this->assertCount(1, $found);
        $this->assertSame($customer['id'], $found[0]['id']);
        $this->assertSame('Maluti Events Co', $found[0]['label']);
        $this->assertStringContainsString($customer['customer_number'], $found[0]['detail']);

        $this->assertApiError($this->api('get', 'documents/owners?owner_type=planet', $tenant['token']), 422);
    }
}
