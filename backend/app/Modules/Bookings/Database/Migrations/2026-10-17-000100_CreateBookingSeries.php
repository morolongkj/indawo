<?php

namespace App\Modules\Bookings\Database\Migrations;

use App\Core\Database\Migration;

/** Recurring booking series: one series row, one ordinary booking per occurrence. */
class CreateBookingSeries extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'        => $this->uuid(),
            'customer_id'      => $this->uuid(),
            'title'            => $this->string(191),
            'status'           => $this->string(20, false, 'active'),
            'recurrence'       => $this->json(false),
            'template'         => $this->json(false),
            'occurrence_count' => $this->int(false, 0),
            'skipped'          => $this->json(),
            'created_by'       => $this->uuid(true),
            'cancelled_at'     => $this->datetime(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'branch_id', 'status']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('booking_series');

        $this->forge->addColumn('bookings', [
            'series_id'    => $this->uuid(true),
            'series_index' => $this->int(true),
        ]);
        $this->forge->addKey(['tenant_id', 'series_id', 'series_index'], false, false, 'bookings_series_idx');
        $this->forge->processIndexes('bookings');
    }

    public function down(): void
    {
        $this->forge->dropKey('bookings', 'bookings_series_idx', false);
        $this->forge->dropColumn('bookings', ['series_id', 'series_index']);
        $this->forge->dropTable('booking_series', true);
    }
}
