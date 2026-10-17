<?php

namespace App\Modules\Marketplace\Database\Migrations;

use App\Core\Database\Migration;

class CreateMarketplaceTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'marketplace_enabled' => $this->bool(), 'public_profile_enabled' => $this->bool(true),
            'headline' => $this->string(191, true), 'description' => $this->text(), 'cover_image_path' => $this->string(255, true),
            'business_types' => $this->json(), 'is_featured' => $this->bool(), 'is_promoted' => $this->bool(),
            'promotion_start' => $this->datetime(), 'promotion_end' => $this->datetime(), 'promotion_priority' => $this->int(false, 0),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('tenant_id');
        $this->forge->addKey(['marketplace_enabled', 'is_featured', 'promotion_priority']);
        $this->tenantForeignKey();
        $this->createTable('marketplace_profiles');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'resource_id' => $this->uuid(true), 'promotion_type' => $this->string(30), 'placement' => $this->string(50),
            'starts_at' => $this->datetime(), 'ends_at' => $this->datetime(), 'priority' => $this->int(false, 0),
            'status' => $this->string(20, false, 'draft'), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'status', 'starts_at', 'ends_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('resource_id', 'resources', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('marketplace_promotions');

        $this->forge->addField([
            ...$this->idColumn(), 'tenant_id' => $this->uuid(true),
            'title' => $this->string(191), 'description' => $this->text(), 'image_path' => $this->string(255),
            'mobile_image_path' => $this->string(255, true), 'target_url' => $this->string(500),
            'placement' => $this->string(50), 'advert_type' => $this->string(30, false, 'banner'),
            'advertiser_name' => $this->string(191), 'start_at' => $this->datetime(), 'end_at' => $this->datetime(),
            'priority' => $this->int(false, 0), 'status' => $this->string(20, false, 'draft'), 'targeting' => $this->json(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['placement', 'status', 'start_at', 'end_at', 'priority']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('adverts');
    }

    public function down(): void
    {
        foreach (['adverts', 'marketplace_promotions', 'marketplace_profiles'] as $table) $this->forge->dropTable($table, true);
    }
}
