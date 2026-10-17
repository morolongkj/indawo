<?php

namespace App\Modules\Marketplace\Database\Migrations;

use App\Core\Database\Migration;

/** Commission ledger plus billing/tracking fields for paid promotions and adverts. */
class AddMarketplaceMonetisation extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'source_type'           => $this->string(20),
            'source_id'             => $this->uuid(),
            'booking_id'            => $this->uuid(true),
            'reference'             => $this->string(40),
            'booking_source'        => $this->string(30),
            'gross_amount'          => $this->decimal(),
            'commission_percentage' => $this->decimal(5, 2),
            'commission_amount'     => $this->decimal(),
            'platform_fee'          => $this->decimal(),
            'currency'              => $this->string(3),
            'status'                => $this->string(20, false, 'pending'),
            'earned_at'             => $this->datetime(),
            'settled_at'            => $this->datetime(),
            'settlement_reference'  => $this->string(100, true),
            'notes'                 => $this->string(500, true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'source_type', 'source_id']);
        $this->forge->addKey(['status', 'created_at']);
        $this->forge->addKey(['tenant_id', 'status']);
        $this->tenantForeignKey();
        $this->createTable('marketplace_commissions');

        $this->forge->addColumn('marketplace_promotions', [
            'title'             => $this->string(150, true),
            'event_id'          => $this->uuid(true),
            'price'             => $this->decimal(),
            'currency'          => $this->string(3, false, 'USD'),
            'billing_reference' => $this->string(100, true),
            'payment_status'    => $this->string(20, false, 'unpaid'),
            'notes'             => $this->string(500, true),
        ]);
        $this->forge->addColumn('adverts', [
            'price'             => $this->decimal(),
            'currency'          => $this->string(3, false, 'USD'),
            'billing_reference' => $this->string(100, true),
            'payment_status'    => $this->string(20, false, 'unpaid'),
            'impressions'       => $this->int(false, 0),
            'clicks'            => $this->int(false, 0),
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('marketplace_commissions', true);
        $this->forge->dropColumn('marketplace_promotions', ['title', 'event_id', 'price', 'currency', 'billing_reference', 'payment_status', 'notes']);
        $this->forge->dropColumn('adverts', ['price', 'currency', 'billing_reference', 'payment_status', 'impressions', 'clicks']);
    }
}
