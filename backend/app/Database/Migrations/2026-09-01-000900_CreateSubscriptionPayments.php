<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

/** Manual SaaS subscription payments (EFT/cash) recorded by the platform team. */
class CreateSubscriptionPayments extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'subscription_id' => $this->uuid(),
            'plan_id'         => $this->uuid(),
            'amount'          => $this->decimal(),
            'currency'        => $this->string(3),
            'billing_cycle'   => $this->string(10),
            'period_start'    => $this->datetime(false),
            'period_end'      => $this->datetime(false),
            'method'          => $this->string(30),
            'reference'       => $this->string(100, true),
            'received_at'     => $this->datetime(false),
            'recorded_by'     => $this->uuid(true),
            'notes'           => $this->string(500, true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'received_at']);
        $this->forge->addUniqueKey(['tenant_id', 'reference']);
        $this->tenantForeignKey();
        $this->createTable('subscription_payments');
    }

    public function down(): void
    {
        $this->forge->dropTable('subscription_payments', true);
    }
}
