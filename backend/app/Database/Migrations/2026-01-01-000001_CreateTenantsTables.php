<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

class CreateTenantsTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            'name'                => $this->string(191),
            'legal_name'          => $this->string(191, true),
            'slug'                => $this->string(100),
            'email'               => $this->string(191, true),
            'phone'               => $this->string(50, true),
            'website'             => $this->string(191, true),
            'country'             => $this->string(2, true),
            'currency'            => $this->string(3, false, 'LSL'),
            'timezone'            => $this->string(64, false, 'Africa/Maseru'),
            'locale'              => $this->string(10, false, 'en'),
            'logo_path'           => $this->string(255, true),
            'address'             => $this->json(),
            'tax_number'          => $this->string(64, true),
            'registration_number' => $this->string(64, true),
            'branding'            => $this->json(),
            'settings'            => $this->json(),
            'status'              => $this->string(20, false, 'trial'),
            'status_changed_at'   => $this->datetime(),
            'trial_ends_at'       => $this->datetime(),
            'suspended_at'        => $this->datetime(),
            'cancelled_at'        => $this->datetime(),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('slug');
        $this->forge->addKey('status');
        $this->createTable('tenants');

        // Future: custom domains per tenant (bookings.mylodge.co.ls)
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'domain'      => $this->string(191),
            'is_primary'  => $this->bool(),
            'verified_at' => $this->datetime(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('domain');
        $this->forge->addKey('tenant_id');
        $this->tenantForeignKey();
        $this->createTable('tenant_domains');
    }

    public function down(): void
    {
        $this->forge->dropTable('tenant_domains', true);
        $this->forge->dropTable('tenants', true);
    }
}
