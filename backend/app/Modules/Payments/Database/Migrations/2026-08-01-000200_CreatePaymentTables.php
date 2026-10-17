<?php

namespace App\Modules\Payments\Database\Migrations;

use App\Core\Database\Migration;

class CreatePaymentTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'          => $this->uuid(),
            'customer_id'        => $this->uuid(),
            'invoice_id'         => $this->uuid(true),
            'payment_number'     => $this->string(24),
            'provider'           => $this->string(30),
            'status'             => $this->string(20, false, 'pending'),
            'amount'             => $this->decimal(),
            'amount_allocated'   => $this->decimal(),
            'amount_refunded'    => $this->decimal(),
            'currency'           => $this->string(3),
            'channel'            => $this->string(20, false, 'staff'),
            'external_reference' => $this->string(191, true),
            'provider_reference' => $this->string(191, true),
            'provider_data'      => $this->json(),
            'idempotency_key'    => $this->string(100, true),
            'received_at'        => $this->datetime(),
            'proof_path'         => $this->string(255, true),
            'proof_name'         => $this->string(191, true),
            'proof_mime'         => $this->string(100, true),
            'proof_size'         => $this->int(true),
            'proof_uploaded_at'  => $this->datetime(),
            'reviewed_by'        => $this->uuid(true),
            'reviewed_at'        => $this->datetime(),
            'rejection_reason'   => $this->string(500, true),
            'notes'              => $this->text(),
            'created_by'         => $this->uuid(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'payment_number']);
        $this->forge->addUniqueKey(['tenant_id', 'idempotency_key']);
        $this->forge->addKey(['tenant_id', 'status', 'created_at']);
        $this->forge->addKey(['tenant_id', 'invoice_id']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['tenant_id', 'provider', 'provider_reference']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'received_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('invoice_id', 'invoices', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('payments');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'payment_id' => $this->uuid(),
            'invoice_id' => $this->uuid(),
            'amount'     => $this->decimal(),
            'created_by' => $this->uuid(true),
            'created_at' => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'payment_id']);
        $this->forge->addKey(['tenant_id', 'invoice_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('invoice_id', 'invoices', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('payment_allocations');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'      => $this->uuid(),
            'payment_id'     => $this->uuid(),
            'invoice_id'     => $this->uuid(true),
            'customer_id'    => $this->uuid(),
            'receipt_number' => $this->string(24),
            'amount'         => $this->decimal(),
            'currency'       => $this->string(3),
            'balance_after'  => $this->decimal(12, 2, true, '0.00'),
            'snapshot'       => $this->json(),
            'issued_at'      => $this->datetime(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'receipt_number']);
        $this->forge->addUniqueKey(['tenant_id', 'payment_id']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('receipts');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'          => $this->uuid(),
            'payment_id'         => $this->uuid(),
            'invoice_id'         => $this->uuid(true),
            'customer_id'        => $this->uuid(),
            'refund_number'      => $this->string(24),
            'amount'             => $this->decimal(),
            'currency'           => $this->string(3),
            'reason'             => $this->string(500),
            'status'             => $this->string(20, false, 'pending'),
            'provider_reference' => $this->string(191, true),
            'idempotency_key'    => $this->string(100, true),
            'processed_at'       => $this->datetime(),
            'created_by'         => $this->uuid(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'refund_number']);
        $this->forge->addUniqueKey(['tenant_id', 'idempotency_key']);
        $this->forge->addKey(['tenant_id', 'payment_id']);
        $this->forge->addKey(['tenant_id', 'invoice_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('refunds');
    }

    public function down(): void
    {
        foreach (['refunds', 'receipts', 'payment_allocations', 'payments'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
