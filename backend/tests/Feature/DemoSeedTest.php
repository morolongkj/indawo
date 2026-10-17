<?php

namespace Tests\Feature;

use App\Database\Seeds\DemoBusinessSeeder;
use App\Database\Seeds\DemoSeeder;
use App\Models\TenantModel;
use Tests\Support\TestCase;

final class DemoSeedTest extends TestCase
{
    public function testDemoSeedBuildsTheConnectedConferenceScenarioIdempotently(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoBusinessSeeder::class);
        $this->seed(DemoBusinessSeeder::class);

        $tenant = (new TenantModel())->findBySlug(DemoSeeder::SLUG);
        $this->assertSame('Indawo Demo Lodge & Conference Centre', $tenant['name']);
        $db = db_connect();
        $customer = $db->table('customers')->where('organisation_name', 'ABC Leadership Institute')->get()->getResultArray();
        $this->assertCount(1, $customer);
        $booking = $db->table('bookings')->where('customer_id', $customer[0]['id'])->get()->getResultArray();
        $this->assertCount(1, $booking);
        $this->assertSame('confirmed', $booking[0]['status']);
        foreach (['accommodation_stays', 'catering_orders', 'events', 'quotations', 'invoices'] as $table) {
            $this->assertSame(1, $db->table($table)->where('booking_id', $booking[0]['id'])->countAllResults(), $table);
        }
        $invoice = $db->table('invoices')->where('booking_id', $booking[0]['id'])->get()->getRowArray();
        $this->assertSame('partially_paid', $invoice['status']);
        $this->assertSame(1, $db->table('receipts')->where('invoice_id', $invoice['id'])->countAllResults());
        $this->assertSame(5, $db->table('operational_tasks')->where('booking_id', $booking[0]['id'])->countAllResults());
        $this->assertSame(2, $db->table('tickets')->where('status', 'issued')->countAllResults());
        $this->assertSame(1, $db->table('marketplace_promotions')->where('tenant_id', $tenant['id'])->countAllResults());

        $venue = (new TenantModel())->findBySlug('maseru-civic-hall');
        $this->assertNotNull($venue);
        $this->resetKernelCaches();
        $this->assertFalse(service('moduleService')->isEnabled('accommodation', $venue['id']));
        $this->assertTrue(service('moduleService')->isEnabled('finance', $venue['id']));
    }
}
