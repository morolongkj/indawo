<?php

namespace App\Modules\Customers\Database\Migrations;

use App\Core\Database\Migration;

class CreateCustomersTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'customer_number'     => $this->string(24),
            'type'                => $this->string(20, false, 'individual'),
            'name'                => $this->string(150),
            'organisation_name'   => $this->string(191, true),
            'email'               => $this->string(191, true),
            'phone'               => $this->string(50, true),
            'alternate_phone'     => $this->string(50, true),
            'id_number'           => $this->string(80, true),
            'registration_number' => $this->string(100, true),
            'tax_number'          => $this->string(100, true),
            'address'             => $this->json(),
            'billing_address'     => $this->json(),
            'notes'               => $this->text(),
            'status'              => $this->string(20, false, 'active'),
            'source'              => $this->string(30, false, 'internal'),
            'created_by'          => $this->uuid(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'customer_number']);
        $this->forge->addKey(['tenant_id', 'name']);
        $this->forge->addKey(['tenant_id', 'email']);
        $this->forge->addKey(['tenant_id', 'status']);
        $this->tenantForeignKey();
        $this->createTable('customers');
    }

    public function down(): void
    {
        $this->forge->dropTable('customers', true);
    }
}
