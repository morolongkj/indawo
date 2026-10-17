<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

class CreatePlatformTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            'name'          => $this->string(150),
            'email'         => $this->string(191),
            'password_hash' => $this->string(255),
            'is_active'     => $this->bool(true),
            'last_login_at' => $this->datetime(),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('email');
        $this->createTable('platform_admins');

        $this->forge->addField([
            'setting_key' => $this->string(100),
            'value'       => $this->text(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('setting_key');
        $this->createTable('platform_settings');

        $this->forge->addField([
            ...$this->idColumn(),
            'subject_type' => $this->string(20),    // user | platform
            'subject_id'   => $this->uuid(),
            'tenant_id'    => $this->uuid(true),
            'family_id'    => $this->uuid(),
            'token_hash'   => $this->string(64),
            'expires_at'   => $this->datetime(false),
            'revoked_at'   => $this->datetime(),
            'replaced_by'  => $this->uuid(true),
            'ip_address'   => $this->string(45, true),
            'user_agent'   => $this->string(255, true),
            'created_at'   => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['subject_type', 'subject_id']);
        $this->forge->addKey('family_id');
        $this->forge->addKey('tenant_id');
        $this->createTable('refresh_tokens');

        $this->forge->addField([
            ...$this->idColumn(),
            'tenant_id'  => $this->uuid(true),
            'actor_type' => $this->string(20),       // user | platform | system | public
            'user_id'    => $this->uuid(true),
            'user_name'  => $this->string(191, true),
            'action'     => $this->string(100),
            'entity'     => $this->string(64, true),
            'entity_id'  => $this->string(64, true),
            'old_values' => $this->json(),
            'new_values' => $this->json(),
            'metadata'   => $this->json(),
            'ip_address' => $this->string(45, true),
            'user_agent' => $this->string(255, true),
            'created_at' => $this->datetime(false),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'created_at']);
        $this->forge->addKey(['entity', 'entity_id']);
        $this->forge->addKey('action');
        $this->forge->addKey('user_id');
        $this->createTable('audit_logs');
    }

    public function down(): void
    {
        foreach (['audit_logs', 'refresh_tokens', 'platform_settings', 'platform_admins'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
