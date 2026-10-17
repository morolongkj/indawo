<?php

namespace App\Modules\Bookings\Database\Migrations;

use App\Core\Database\Migration;

class CreateBookingPackages extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'name' => $this->string(150), 'description' => $this->text(), 'package_type' => $this->string(30, false, 'other'),
            'pricing_type' => $this->string(20, false, 'fixed'), 'price' => $this->decimal(), 'currency' => $this->string(3),
            'minimum_quantity' => $this->int(false, 1), 'is_public' => $this->bool(), 'active' => $this->bool(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'active', 'package_type']);
        $this->tenantForeignKey();
        $this->createTable('booking_packages');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'package_id' => $this->uuid(), 'component_type' => $this->string(20), 'reference_id' => $this->uuid(true),
            'description' => $this->string(255), 'quantity' => $this->int(false, 1), 'notes' => $this->string(500, true),
            'sort_order' => $this->int(false, 0), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'package_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('package_id', 'booking_packages', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('booking_package_items');
    }

    public function down(): void
    {
        $this->forge->dropTable('booking_package_items', true);
        $this->forge->dropTable('booking_packages', true);
    }
}
