<?php

namespace App\Core\Database;

use CodeIgniter\Database\Migration as BaseMigration;

/**
 * Migration helpers so every module declares columns the same way:
 * CHAR(36) UUID keys, tenant_id, timestamps, soft deletes and JSON columns.
 * Works on MySQL 8 (production) and SQLite (tests).
 */
abstract class Migration extends BaseMigration
{
    protected function uuid(bool $nullable = false): array
    {
        return ['type' => 'CHAR', 'constraint' => 36, 'null' => $nullable];
    }

    protected function idColumn(): array
    {
        return ['id' => $this->uuid()];
    }

    protected function tenantColumn(): array
    {
        return ['tenant_id' => $this->uuid()];
    }

    protected function string(int $length = 191, bool $nullable = false, ?string $default = null): array
    {
        $field = ['type' => 'VARCHAR', 'constraint' => $length, 'null' => $nullable];
        if ($default !== null) {
            $field['default'] = $default;
        }

        return $field;
    }

    protected function text(bool $nullable = true): array
    {
        return ['type' => 'TEXT', 'null' => $nullable];
    }

    protected function json(bool $nullable = true): array
    {
        return ['type' => $this->db->DBDriver === 'MySQLi' ? 'JSON' : 'TEXT', 'null' => $nullable];
    }

    protected function bool(bool $default = false): array
    {
        return ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => $default ? 1 : 0];
    }

    protected function int(bool $nullable = true, ?int $default = null): array
    {
        $field = ['type' => 'INT', 'null' => $nullable];
        if ($default !== null) {
            $field['default'] = $default;
        }

        return $field;
    }

    protected function decimal(int $precision = 12, int $scale = 2, bool $nullable = false, string $default = '0.00'): array
    {
        return ['type' => 'DECIMAL', 'constraint' => "{$precision},{$scale}", 'null' => $nullable, 'default' => $default];
    }

    protected function datetime(bool $nullable = true): array
    {
        return ['type' => 'DATETIME', 'null' => $nullable];
    }

    protected function timestamps(bool $softDeletes = false): array
    {
        $fields = [
            'created_at' => $this->datetime(),
            'updated_at' => $this->datetime(),
        ];
        if ($softDeletes) {
            $fields['deleted_at'] = $this->datetime();
        }

        return $fields;
    }

    protected function createTable(string $table): void
    {
        $attributes = $this->db->DBDriver === 'MySQLi'
            ? ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_unicode_ci']
            : [];

        $this->forge->createTable($table, true, $attributes);
    }

    protected function tenantForeignKey(): void
    {
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
    }
}
