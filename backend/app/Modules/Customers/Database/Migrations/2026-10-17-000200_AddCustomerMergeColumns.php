<?php

namespace App\Modules\Customers\Database\Migrations;

use App\Core\Database\Migration;

/** Tombstone link from a merged (soft-deleted) duplicate to the surviving customer. */
class AddCustomerMergeColumns extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('customers', [
            'merged_into_id' => $this->uuid(true),
            'merged_at'      => $this->datetime(true),
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('customers', ['merged_into_id', 'merged_at']);
    }
}
