<?php

namespace App\Modules\Ticketing\Database\Migrations;

use App\Core\Database\Migration;

class CreateTicketingTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_id'         => $this->uuid(),
            'name'             => $this->string(120),
            'description'      => $this->string(500, true),
            'kind'             => $this->string(20, false, 'general'),
            'price'            => $this->decimal(),
            'currency'         => $this->string(3),
            'capacity'         => $this->int(true),
            'sold_count'       => $this->int(false, 0),
            'sale_starts_at'   => $this->datetime(),
            'sale_ends_at'     => $this->datetime(),
            'max_per_order'    => $this->int(false, 10),
            'max_per_customer' => $this->int(true),
            'status'           => $this->string(20, false, 'active'),
            'sort_order'       => $this->int(false, 0),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'event_id', 'status']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('ticket_types');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'branch_id'       => $this->uuid(),
            'event_id'        => $this->uuid(),
            'customer_id'     => $this->uuid(),
            'invoice_id'      => $this->uuid(true),
            'order_number'    => $this->string(24),
            'status'          => $this->string(20, false, 'reserved'),
            'source'          => $this->string(30, false, 'internal'),
            'quantity'        => $this->int(false, 0),
            'total'           => $this->decimal(),
            'currency'        => $this->string(3),
            'buyer_name'      => $this->string(150),
            'buyer_email'     => $this->string(191, true),
            'buyer_phone'     => $this->string(50, true),
            'idempotency_key' => $this->string(100, true),
            'reserved_until'  => $this->datetime(),
            'paid_at'         => $this->datetime(),
            'cancelled_at'    => $this->datetime(),
            'created_by'      => $this->uuid(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'order_number']);
        $this->forge->addUniqueKey(['tenant_id', 'idempotency_key']);
        $this->forge->addKey(['tenant_id', 'event_id', 'status']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['tenant_id', 'invoice_id']);
        $this->forge->addKey(['tenant_id', 'status', 'reserved_until']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('event_id', 'events', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('ticket_orders');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'order_id'        => $this->uuid(),
            'event_id'        => $this->uuid(),
            'ticket_type_id'  => $this->uuid(),
            'customer_id'     => $this->uuid(),
            'ticket_number'   => $this->string(32),
            'code'            => $this->string(32),
            'status'          => $this->string(20, false, 'reserved'),
            'price'           => $this->decimal(),
            'attendee_name'   => $this->string(150, true),
            'attendee_email'  => $this->string(191, true),
            'issued_at'       => $this->datetime(),
            'checked_in_at'   => $this->datetime(),
            'checked_in_by'   => $this->uuid(true),
            'cancelled_at'    => $this->datetime(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addUniqueKey(['tenant_id', 'ticket_number']);
        $this->forge->addKey(['tenant_id', 'event_id', 'status']);
        $this->forge->addKey(['tenant_id', 'order_id']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['tenant_id', 'ticket_type_id', 'status']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('order_id', 'ticket_orders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('ticket_type_id', 'ticket_types', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('tickets');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_id'   => $this->uuid(),
            'ticket_id'  => $this->uuid(true),
            'result'     => $this->string(20),
            'gate'       => $this->string(60, true),
            'scanned_by' => $this->uuid(true),
            'scanned_at' => $this->datetime(false),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'event_id', 'scanned_at']);
        $this->forge->addKey(['tenant_id', 'ticket_id']);
        $this->tenantForeignKey();
        $this->createTable('ticket_checkins');
    }

    public function down(): void
    {
        foreach (['ticket_checkins', 'tickets', 'ticket_orders', 'ticket_types'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
