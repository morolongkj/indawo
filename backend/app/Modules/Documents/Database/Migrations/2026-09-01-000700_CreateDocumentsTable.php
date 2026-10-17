<?php

namespace App\Modules\Documents\Database\Migrations;

use App\Core\Database\Migration;

class CreateDocumentsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'owner_type' => $this->string(20), 'owner_id' => $this->uuid(), 'customer_id' => $this->uuid(true),
            'category' => $this->string(30, false, 'other'), 'title' => $this->string(191), 'storage_path' => $this->string(255),
            'original_name' => $this->string(191), 'mime_type' => $this->string(100), 'size_bytes' => $this->int(false, 0),
            'checksum' => $this->string(64), 'visibility' => $this->string(20, false, 'internal'),
            'uploaded_by_user' => $this->uuid(true), 'uploaded_by_customer' => $this->uuid(true), 'notes' => $this->string(500, true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'owner_type', 'owner_id']);
        $this->forge->addKey(['tenant_id', 'customer_id', 'visibility']);
        $this->forge->addKey(['tenant_id', 'category']);
        $this->tenantForeignKey();
        $this->createTable('documents');
    }

    public function down(): void
    {
        $this->forge->dropTable('documents', true);
    }
}
