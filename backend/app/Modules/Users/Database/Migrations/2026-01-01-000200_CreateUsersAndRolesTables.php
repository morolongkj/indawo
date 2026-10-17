<?php

namespace App\Modules\Users\Database\Migrations;

use App\Core\Database\Migration;

class CreateUsersAndRolesTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'name'                => $this->string(150),
            'email'               => $this->string(191),
            'phone'               => $this->string(50, true),
            'job_title'           => $this->string(100, true),
            'password_hash'       => $this->string(255),
            'status'              => $this->string(20, false, 'active'),
            'all_branches'        => $this->bool(true),
            'last_login_at'       => $this->datetime(),
            'password_changed_at' => $this->datetime(),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'email']);
        $this->forge->addKey('email');
        $this->forge->addKey(['tenant_id', 'status']);
        $this->tenantForeignKey();
        $this->createTable('users');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'name'        => $this->string(100),
            'slug'        => $this->string(100),
            'description' => $this->string(255, true),
            'is_system'   => $this->bool(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'slug']);
        $this->tenantForeignKey();
        $this->createTable('roles');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'role_id'        => $this->uuid(),
            'permission_key' => $this->string(100), // concrete key or wildcard ("*", "booking.*")
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['role_id', 'permission_key']);
        $this->forge->addKey('tenant_id');
        $this->tenantForeignKey();
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('role_permissions');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'user_id' => $this->uuid(),
            'role_id' => $this->uuid(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['user_id', 'role_id']);
        $this->forge->addKey('tenant_id');
        $this->tenantForeignKey();
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('user_roles');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'user_id'   => $this->uuid(),
            'branch_id' => $this->uuid(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['user_id', 'branch_id']);
        $this->forge->addKey(['tenant_id', 'branch_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('user_branches');
    }

    public function down(): void
    {
        foreach (['user_branches', 'user_roles', 'role_permissions', 'roles', 'users'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
