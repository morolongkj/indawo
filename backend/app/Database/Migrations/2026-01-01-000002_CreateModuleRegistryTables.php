<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

/**
 * Module / permission / feature catalog. Rows are synced from module
 * manifests by `php spark indawo:sync`.
 */
class CreateModuleRegistryTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'module_key'   => $this->string(64),
            'name'         => $this->string(100),
            'description'  => $this->string(255, true),
            'is_core'      => $this->bool(),
            'dependencies' => $this->json(),
            'status'       => $this->string(20, false, 'active'),
            'icon'         => $this->string(64, true),
            'sort_order'   => $this->int(false, 100),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('module_key');
        $this->createTable('modules');

        $this->forge->addField([
            'permission_key' => $this->string(100),
            'module_key'     => $this->string(64),
            'description'    => $this->string(255, true),
            'group_name'     => $this->string(100, true),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('permission_key');
        $this->forge->addKey('module_key');
        $this->forge->addForeignKey('module_key', 'modules', 'module_key', 'CASCADE', 'CASCADE');
        $this->createTable('permissions');

        $this->forge->addField([
            'feature_key'     => $this->string(64),
            'module_key'      => $this->string(64),
            'name'            => $this->string(100),
            'description'     => $this->string(255, true),
            'default_enabled' => $this->bool(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('feature_key');
        $this->forge->addKey('module_key');
        $this->forge->addForeignKey('module_key', 'modules', 'module_key', 'CASCADE', 'CASCADE');
        $this->createTable('features');
    }

    public function down(): void
    {
        $this->forge->dropTable('features', true);
        $this->forge->dropTable('permissions', true);
        $this->forge->dropTable('modules', true);
    }
}
