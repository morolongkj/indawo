<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

/** document_sequences.next_value (next to issue) → issued_count (last issued). */
class RenameDocumentSequenceValue extends Migration
{
    public function up(): void
    {
        $this->forge->modifyColumn('document_sequences', ['next_value' => ['name' => 'issued_count', 'type' => 'INT', 'null' => false, 'default' => 0]]);
        $this->db->query('UPDATE document_sequences SET issued_count = CASE WHEN issued_count > 0 THEN issued_count - 1 ELSE 0 END');
    }

    public function down(): void
    {
        $this->db->query('UPDATE document_sequences SET issued_count = issued_count + 1');
        $this->forge->modifyColumn('document_sequences', ['issued_count' => ['name' => 'next_value', 'type' => 'INT', 'null' => false, 'default' => 1]]);
    }
}
