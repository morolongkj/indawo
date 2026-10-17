<?php

namespace App\Modules\Resources\Database\Migrations;

use App\Core\Database\Migration;

/**
 * Generic resource engine: one abstraction for halls, rooms, equipment,
 * vehicles, grounds … with closures (blackouts / maintenance) and pricing rules.
 *
 * Datetimes are stored as the organisation's local wall-clock time.
 */
class CreateResourceTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'name'                 => $this->string(100),
            'slug'                 => $this->string(100),
            'description'          => $this->string(255, true),
            'icon'                 => $this->string(64, true),
            'category'             => $this->string(30, false, 'venue'), // venue|room|accommodation|equipment|vehicle|outdoor|other
            'default_booking_mode' => $this->string(20, false, 'hourly'),
            'custom_fields'        => $this->json(),  // field definitions
            'is_active'            => $this->bool(true),
            'sort_order'           => $this->int(false, 0),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'slug']);
        $this->tenantForeignKey();
        $this->createTable('resource_types');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'name' => $this->string(100),
            'icon' => $this->string(64, true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'name']);
        $this->tenantForeignKey();
        $this->createTable('amenities');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'         => $this->uuid(),
            'resource_type_id'  => $this->uuid(),
            'name'              => $this->string(150),
            'code'              => $this->string(30),
            'description'       => $this->text(),
            'capacity'          => $this->int(),
            'quantity'          => $this->int(false, 1),          // units available (quantity mode)
            'booking_mode'      => $this->string(20, false, 'hourly'), // hourly|daily|nightly|multi_day|quantity|flexible
            'status'            => $this->string(20, false, 'active'),  // active|inactive|maintenance
            'price'             => $this->decimal(),
            'currency'          => $this->string(3, true),
            'deposit'           => $this->decimal(),
            'minimum_duration'  => $this->int(),   // minutes (hourly/flexible) or days/nights
            'maximum_duration'  => $this->int(),
            'buffer_before'     => $this->int(false, 0), // minutes
            'buffer_after'      => $this->int(false, 0),
            'check_in_time'     => $this->string(5, true),  // HH:MM (nightly)
            'check_out_time'    => $this->string(5, true),
            'operating_hours'   => $this->json(),  // {"mon":{"open":"08:00","close":"22:00"}, "sun":null}
            'publicly_bookable' => $this->bool(),
            'requires_approval' => $this->bool(),
            'images'            => $this->json(),
            'attributes'        => $this->json(),  // custom field values
            'configuration'     => $this->json(),
            'sort_order'        => $this->int(false, 0),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addKey(['tenant_id', 'branch_id']);
        $this->forge->addKey(['tenant_id', 'status']);
        $this->forge->addKey('resource_type_id');
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('resource_type_id', 'resource_types', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('resources');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'resource_id' => $this->uuid(),
            'amenity_id'  => $this->uuid(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['resource_id', 'amenity_id']);
        $this->forge->addKey('tenant_id');
        $this->tenantForeignKey();
        $this->forge->addForeignKey('resource_id', 'resources', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('amenity_id', 'amenities', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('resource_amenities');

        // Blackouts, maintenance and closures. Scope: one resource, a whole
        // branch (resource_id NULL, branch_id set) or the organisation (both NULL).
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'resource_id' => $this->uuid(true),
            'branch_id'   => $this->uuid(true),
            'type'        => $this->string(20, false, 'blackout'), // blackout|maintenance|closure
            'title'       => $this->string(150),
            'starts_at'   => $this->datetime(false),
            'ends_at'     => $this->datetime(false),
            'quantity'    => $this->int(),       // units withdrawn (quantity resources); NULL = all
            'notes'       => $this->text(),
            'created_by'  => $this->uuid(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'resource_id', 'starts_at', 'ends_at']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'starts_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('resource_id', 'resources', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('resource_closures');

        // Pricing basics: weekend / seasonal / day-of-week adjustments.
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'resource_id'  => $this->uuid(),
            'name'         => $this->string(100),
            'rule_type'    => $this->string(20, false, 'override'), // override (price per unit) | percentage (+/- %)
            'value'        => $this->decimal(12, 2),
            'days_of_week' => $this->json(),     // [1..7] ISO weekdays; NULL = every day
            'starts_on'    => ['type' => 'DATE', 'null' => true],
            'ends_on'      => ['type' => 'DATE', 'null' => true],
            'priority'     => $this->int(false, 0),
            'is_active'    => $this->bool(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'resource_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('resource_id', 'resources', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('resource_price_rules');
    }

    public function down(): void
    {
        foreach (['resource_price_rules', 'resource_closures', 'resource_amenities', 'resources', 'amenities', 'resource_types'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
