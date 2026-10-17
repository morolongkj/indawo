<?php

namespace App\Modules\Bookings\Database\Migrations;

use App\Core\Database\Migration;

class CreateBookingTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'       => $this->uuid(),
            'customer_id'     => $this->uuid(),
            'booking_number'  => $this->string(24),
            'title'           => $this->string(191),
            'status'          => $this->string(30, false, 'draft'),
            'source'          => $this->string(30, false, 'internal'),
            'currency'        => $this->string(3),
            'attendee_count'  => $this->int(true),
            'starts_at'       => $this->datetime(true),
            'ends_at'         => $this->datetime(true),
            'subtotal'        => $this->decimal(),
            'discount'        => $this->decimal(),
            'tax'             => $this->decimal(),
            'total'           => $this->decimal(),
            'deposit_required'=> $this->decimal(),
            'hold_expires_at' => $this->datetime(true),
            'notes'           => $this->text(),
            'internal_notes'  => $this->text(),
            'created_by'      => $this->uuid(true),
            'cancelled_at'    => $this->datetime(true),
            'cancelled_by'    => $this->uuid(true),
            'cancellation_reason' => $this->string(500, true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'booking_number']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'status']);
        $this->forge->addKey(['tenant_id', 'customer_id', 'created_at']);
        $this->forge->addKey(['tenant_id', 'starts_at', 'ends_at']);
        $this->forge->addKey(['tenant_id', 'hold_expires_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('bookings');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'booking_id'       => $this->uuid(),
            'branch_id'        => $this->uuid(),
            'resource_id'      => $this->uuid(),
            'description'      => $this->string(255),
            'quantity'         => $this->int(false, 1),
            'booking_mode'     => $this->string(20),
            'start_datetime'   => $this->datetime(false),
            'end_datetime'     => $this->datetime(false),
            'check_in_date'    => ['type' => 'DATE', 'null' => true],
            'check_out_date'   => ['type' => 'DATE', 'null' => true],
            'pricing_unit'     => $this->string(30),
            'unit_price'       => $this->decimal(),
            'subtotal'         => $this->decimal(),
            'discount'         => $this->decimal(),
            'tax'              => $this->decimal(),
            'total'            => $this->decimal(),
            'pricing_snapshot' => $this->json(),
            'notes'            => $this->text(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'branch_id']);
        $this->forge->addKey(['tenant_id', 'resource_id', 'start_datetime', 'end_datetime']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('resource_id', 'resources', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('booking_items');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'booking_id' => $this->uuid(),
            'from_status' => $this->string(30, true),
            'to_status' => $this->string(30),
            'reason' => $this->string(500, true),
            'changed_by' => $this->uuid(true),
            'created_at' => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'booking_id', 'created_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('booking_status_history');
    }

    public function down(): void
    {
        foreach (['booking_status_history', 'booking_items', 'bookings'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
