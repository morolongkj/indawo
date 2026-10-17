<?php

namespace App\Modules\Finance\Database\Migrations;

use App\Core\Database\Migration;

class CreateFinanceTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'          => $this->uuid(),
            'customer_id'        => $this->uuid(),
            'booking_id'         => $this->uuid(true),
            'event_id'           => $this->uuid(true),
            'quotation_number'   => $this->string(24),
            'title'              => $this->string(191),
            'status'             => $this->string(20, false, 'draft'),
            'current_version'    => $this->int(false, 1),
            'currency'           => $this->string(3),
            'issue_date'         => ['type' => 'DATE', 'null' => true],
            'valid_until'        => ['type' => 'DATE', 'null' => true],
            'subtotal'           => $this->decimal(),
            'discount_total'     => $this->decimal(),
            'tax_total'          => $this->decimal(),
            'total'              => $this->decimal(),
            'notes'              => $this->text(),
            'terms'              => $this->text(),
            'sent_at'            => $this->datetime(),
            'viewed_at'          => $this->datetime(),
            'accepted_at'        => $this->datetime(),
            'accepted_by'        => $this->string(191, true),
            'rejected_at'        => $this->datetime(),
            'rejection_reason'   => $this->string(500, true),
            'converted_at'       => $this->datetime(),
            'invoice_id'         => $this->uuid(true),
            'cancelled_at'       => $this->datetime(),
            'created_by'         => $this->uuid(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'quotation_number']);
        $this->forge->addKey(['tenant_id', 'status', 'valid_until']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'branch_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('quotations');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'quotation_id' => $this->uuid(),
            ...$this->lineColumns(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'quotation_id', 'sort_order']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('quotation_id', 'quotations', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('quotation_items');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'quotation_id'   => $this->uuid(),
            'version'        => $this->int(false),
            'subtotal'       => $this->decimal(),
            'discount_total' => $this->decimal(),
            'tax_total'      => $this->decimal(),
            'total'          => $this->decimal(),
            'valid_until'    => ['type' => 'DATE', 'null' => true],
            'items'          => $this->json(),
            'notes'          => $this->text(),
            'terms'          => $this->text(),
            'change_note'    => $this->string(500, true),
            'created_by'     => $this->uuid(true),
            'created_at'     => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'quotation_id', 'version']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('quotation_id', 'quotations', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('quotation_versions');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'        => $this->uuid(),
            'customer_id'      => $this->uuid(),
            'booking_id'       => $this->uuid(true),
            'quotation_id'     => $this->uuid(true),
            'source_type'      => $this->string(30, true),
            'source_id'        => $this->uuid(true),
            'generation_key'   => $this->string(80, true),
            'invoice_number'   => $this->string(24, true),
            'status'           => $this->string(20, false, 'draft'),
            'currency'         => $this->string(3),
            'issue_date'       => ['type' => 'DATE', 'null' => true],
            'due_date'         => ['type' => 'DATE', 'null' => true],
            'subtotal'         => $this->decimal(),
            'discount_total'   => $this->decimal(),
            'tax_total'        => $this->decimal(),
            'total'            => $this->decimal(),
            'deposit_amount'   => $this->decimal(),
            'amount_paid'      => $this->decimal(),
            'amount_refunded'  => $this->decimal(),
            'amount_credited'  => $this->decimal(),
            'balance_due'      => $this->decimal(),
            'notes'            => $this->text(),
            'terms'            => $this->text(),
            'issued_at'        => $this->datetime(),
            'paid_at'          => $this->datetime(),
            'cancelled_at'     => $this->datetime(),
            'cancellation_reason' => $this->string(500, true),
            'created_by'       => $this->uuid(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'invoice_number']);
        $this->forge->addUniqueKey(['tenant_id', 'generation_key']);
        $this->forge->addKey(['tenant_id', 'status', 'due_date']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'issue_date']);
        $this->forge->addKey(['tenant_id', 'source_type', 'source_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('quotation_id', 'quotations', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('invoices');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'invoice_id' => $this->uuid(),
            ...$this->lineColumns(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'invoice_id', 'sort_order']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('invoice_id', 'invoices', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('invoice_items');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'          => $this->uuid(),
            'invoice_id'         => $this->uuid(),
            'customer_id'        => $this->uuid(),
            'credit_note_number' => $this->string(24),
            'amount'             => $this->decimal(),
            'currency'           => $this->string(3),
            'reason'             => $this->string(500),
            'status'             => $this->string(20, false, 'issued'),
            'issued_at'          => $this->datetime(),
            'created_by'         => $this->uuid(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'credit_note_number']);
        $this->forge->addKey(['tenant_id', 'invoice_id']);
        $this->forge->addKey(['tenant_id', 'branch_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('invoice_id', 'invoices', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('credit_notes');
    }

    /** Shared, snapshot-style commercial line columns. */
    private function lineColumns(): array
    {
        return [
            'item_type'      => $this->string(30, false, 'custom'),
            'reference_type' => $this->string(40, true),
            'reference_id'   => $this->uuid(true),
            'description'    => $this->string(255),
            'detail'         => $this->string(500, true),
            'quantity'       => $this->decimal(12, 2, false, '1.00'),
            'unit'           => $this->string(30, true),
            'unit_price'     => $this->decimal(),
            'discount'       => $this->decimal(),
            'tax_rate'       => $this->decimal(5, 2),
            'tax'            => $this->decimal(),
            'subtotal'       => $this->decimal(),
            'total'          => $this->decimal(),
            'sort_order'     => $this->int(false, 0),
            'metadata'       => $this->json(),
            ...$this->timestamps(),
        ];
    }

    public function down(): void
    {
        foreach (['credit_notes', 'invoice_items', 'invoices', 'quotation_versions', 'quotation_items', 'quotations'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
