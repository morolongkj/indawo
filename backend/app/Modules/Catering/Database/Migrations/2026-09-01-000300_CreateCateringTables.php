<?php

namespace App\Modules\Catering\Database\Migrations;

use App\Core\Database\Migration;

class CreateCateringTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'name' => $this->string(150), 'description' => $this->text(), 'meal_type' => $this->string(20, false, 'custom'),
            'active' => $this->bool(true), ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'meal_type', 'active']);
        $this->tenantForeignKey();
        $this->createTable('menus');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'menu_id' => $this->uuid(), 'name' => $this->string(150), 'description' => $this->string(500, true),
            'dietary_tags' => $this->json(), 'sort_order' => $this->int(false, 0), 'active' => $this->bool(true), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'menu_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('menu_id', 'menus', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('menu_items');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'menu_id' => $this->uuid(true), 'name' => $this->string(150), 'description' => $this->text(),
            'meal_type' => $this->string(20, false, 'custom'), 'pricing_type' => $this->string(20, false, 'per_person'),
            'price' => $this->decimal(), 'currency' => $this->string(3), 'minimum_quantity' => $this->int(false, 1),
            'active' => $this->bool(true), ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'meal_type', 'active']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('menu_id', 'menus', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('meal_packages');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'branch_id' => $this->uuid(), 'customer_id' => $this->uuid(), 'booking_id' => $this->uuid(true), 'event_id' => $this->uuid(true),
            'order_number' => $this->string(24), 'title' => $this->string(191), 'status' => $this->string(20, false, 'draft'),
            'guest_count' => $this->int(true), 'currency' => $this->string(3), 'total' => $this->decimal(),
            'notes' => $this->text(), 'kitchen_notes' => $this->text(), 'confirmed_at' => $this->datetime(), 'cancelled_at' => $this->datetime(),
            'created_by' => $this->uuid(true), ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'order_number']);
        $this->forge->addKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'event_id']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'status']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('catering_orders');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'order_id' => $this->uuid(), 'branch_id' => $this->uuid(), 'meal_package_id' => $this->uuid(true), 'menu_id' => $this->uuid(true),
            'meal_type' => $this->string(20), 'description' => $this->string(255), 'service_date' => ['type' => 'DATE', 'null' => false],
            'service_time' => ['type' => 'TIME', 'null' => true], 'location' => $this->string(150, true),
            'quantity' => $this->int(false, 1), 'days' => $this->int(false, 1), 'pricing_type' => $this->string(20),
            'unit_price' => $this->decimal(), 'total' => $this->decimal(), 'status' => $this->string(20, false, 'pending'),
            'notes' => $this->string(500, true), 'sort_order' => $this->int(false, 0), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'order_id']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'service_date', 'service_time']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('order_id', 'catering_orders', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('catering_order_items');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'order_id' => $this->uuid(), 'order_item_id' => $this->uuid(true), 'requirement' => $this->string(30),
            'quantity' => $this->int(false, 1), 'notes' => $this->string(500, true), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'order_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('order_id', 'catering_orders', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('dietary_requirements');
    }

    public function down(): void
    {
        foreach (['dietary_requirements', 'catering_order_items', 'catering_orders', 'meal_packages', 'menu_items', 'menus'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
