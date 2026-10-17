<?php

namespace App\Modules\Portal\Database\Migrations;

use App\Core\Database\Migration;

class CreatePortalTokens extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'customer_id' => $this->uuid(),
            'token_hash'  => $this->string(64),
            'purpose'     => $this->string(10),
            'scope'       => $this->string(60, true),
            'expires_at'  => $this->datetime(false),
            'used_at'     => $this->datetime(),
            'created_at'  => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey('expires_at');
        $this->tenantForeignKey();
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('customer_portal_tokens');
    }

    public function down(): void
    {
        $this->forge->dropTable('customer_portal_tokens', true);
    }
}
