<?php

namespace App\Modules\Catering\Database\Migrations;

use App\Core\Database\Migration;

/** Where a catering order came from; public package orders follow their booking's status. */
class AddCateringOrderSource extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('catering_orders', ['source' => $this->string(20, false, 'internal')]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('catering_orders', ['source']);
    }
}
