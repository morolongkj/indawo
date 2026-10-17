<?php

namespace App\Modules\Branches\Database\Migrations;

use App\Core\Database\Migration;

class CreateBranchesTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'name'            => $this->string(150),
            'code'            => $this->string(20),
            'email'           => $this->string(191, true),
            'phone'           => $this->string(50, true),
            'address_line1'   => $this->string(191, true),
            'address_line2'   => $this->string(191, true),
            'city'            => $this->string(100, true),
            'region'          => $this->string(100, true),
            'postal_code'     => $this->string(20, true),
            'country'         => $this->string(2, true),
            'timezone'        => $this->string(64, true),
            'latitude'        => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true],
            'longitude'       => ['type' => 'DECIMAL', 'constraint' => '10,7', 'null' => true],
            'operating_hours' => $this->json(),
            'is_main'         => $this->bool(),
            'is_active'       => $this->bool(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addKey(['tenant_id', 'is_active']);
        $this->tenantForeignKey();
        $this->createTable('branches');
    }

    public function down(): void
    {
        $this->forge->dropTable('branches', true);
    }
}
