<?php

namespace App\Modules\Accommodation\Database\Migrations;

use App\Core\Database\Migration;

/** Adds optional guest-to-requirement/allocation links without rewriting the shipped base migration. */
class AddGuestRoomAssignments extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('accommodation_guests', [
            'stay_room_id' => ['type' => 'CHAR', 'constraint' => 36, 'null' => true, 'after' => 'stay_id'],
            'room_allocation_id' => ['type' => 'CHAR', 'constraint' => 36, 'null' => true, 'after' => 'stay_room_id'],
        ]);
        $this->forge->addKey(['tenant_id', 'stay_room_id']);
        $this->forge->addKey(['tenant_id', 'room_allocation_id']);
        $this->forge->addForeignKey('stay_room_id', 'accommodation_stay_rooms', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('room_allocation_id', 'accommodation_room_allocations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->processIndexes('accommodation_guests');
    }

    public function down(): void
    {
        $this->forge->dropForeignKey('accommodation_guests', 'accommodation_guests_stay_room_id_foreign');
        $this->forge->dropForeignKey('accommodation_guests', 'accommodation_guests_room_allocation_id_foreign');
        $this->forge->dropColumn('accommodation_guests', ['stay_room_id', 'room_allocation_id']);
    }
}
