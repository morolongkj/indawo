<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

/**
 * Tenant-scoped, per-period counters for public document numbers
 * (QT-2026-0001, INV-2026-0001, ...). Rows are locked while incremented.
 */
class CreateDocumentSequences extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'sequence_key' => $this->string(20),
            'period'       => $this->string(10),
            'next_value'   => $this->int(false, 1),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'sequence_key', 'period']);
        $this->tenantForeignKey();
        $this->createTable('document_sequences');
    }

    public function down(): void
    {
        $this->forge->dropTable('document_sequences', true);
    }
}
