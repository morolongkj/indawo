<?php

namespace App\Modules\Marketplace\Database\Migrations;

use App\Core\Database\Migration;

/** Verified customer reviews: one per completed booking. */
class CreateMarketplaceReviews extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'customer_id'   => $this->uuid(),
            'booking_id'    => $this->uuid(),
            'resource_id'   => $this->uuid(true),
            'rating'        => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false],
            'title'         => $this->string(150, true),
            'body'          => $this->text(),
            'reviewer_name' => $this->string(100),
            'status'        => $this->string(20, false, 'published'),
            'response'      => $this->text(),
            'responded_at'  => $this->datetime(true),
            'published_at'  => $this->datetime(true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'status', 'published_at']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['tenant_id', 'resource_id', 'status']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('marketplace_reviews');
    }

    public function down(): void
    {
        $this->forge->dropTable('marketplace_reviews', true);
    }
}
