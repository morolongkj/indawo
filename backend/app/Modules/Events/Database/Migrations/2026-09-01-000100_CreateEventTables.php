<?php

namespace App\Modules\Events\Database\Migrations;

use App\Core\Database\Migration;

class CreateEventTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'branch_id'              => $this->uuid(),
            'customer_id'            => $this->uuid(true),
            'booking_id'             => $this->uuid(true),
            'venue_resource_id'      => $this->uuid(true),
            'slug'                   => $this->string(120),
            'name'                   => $this->string(191),
            'summary'                => $this->string(500, true),
            'description'            => $this->text(),
            'event_type'             => $this->string(30, false, 'conference'),
            'status'                 => $this->string(30, false, 'draft'),
            'visibility'             => $this->string(20, false, 'public'),
            'starts_at'              => $this->datetime(false),
            'ends_at'                => $this->datetime(false),
            'venue_name'             => $this->string(191, true),
            'city'                   => $this->string(120, true),
            'capacity'               => $this->int(true),
            'cover_image_path'       => $this->string(255, true),
            'registration_opens_at'  => $this->datetime(),
            'registration_closes_at' => $this->datetime(),
            'published_at'           => $this->datetime(),
            'cancelled_at'           => $this->datetime(),
            'cancellation_reason'    => $this->string(500, true),
            'created_by'             => $this->uuid(true),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'slug']);
        $this->forge->addKey(['tenant_id', 'status', 'starts_at']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'starts_at']);
        $this->forge->addKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'customer_id']);
        $this->forge->addKey(['status', 'visibility', 'starts_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('events');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_id' => $this->uuid(), 'name' => $this->string(120), 'color' => $this->string(7, true), 'sort_order' => $this->int(false, 0),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'event_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('event_tracks');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_id' => $this->uuid(), 'name' => $this->string(150), 'title' => $this->string(150, true),
            'organisation' => $this->string(150, true), 'bio' => $this->text(), 'sort_order' => $this->int(false, 0),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'event_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('event_speakers');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_id' => $this->uuid(), 'track_id' => $this->uuid(true), 'resource_id' => $this->uuid(true),
            'title' => $this->string(191), 'description' => $this->text(), 'session_type' => $this->string(20, false, 'session'),
            'starts_at' => $this->datetime(false), 'ends_at' => $this->datetime(false), 'room' => $this->string(120, true),
            'speaker_ids' => $this->json(), 'sort_order' => $this->int(false, 0),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'event_id', 'starts_at']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('track_id', 'event_tracks', 'id', 'SET NULL', 'CASCADE');
        $this->createTable('event_sessions');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_id' => $this->uuid(), 'customer_id' => $this->uuid(true), 'ticket_id' => $this->uuid(true),
            'name' => $this->string(150), 'email' => $this->string(191, true), 'phone' => $this->string(50, true),
            'organisation' => $this->string(150, true), 'status' => $this->string(20, false, 'registered'),
            'source' => $this->string(20, false, 'manual'), 'dietary_requirements' => $this->string(255, true),
            'notes' => $this->text(), 'checked_in_at' => $this->datetime(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'event_id', 'status']);
        $this->forge->addKey(['tenant_id', 'ticket_id']);
        $this->forge->addKey(['tenant_id', 'event_id', 'email']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('event_attendees');
    }

    public function down(): void
    {
        foreach (['event_attendees', 'event_sessions', 'event_speakers', 'event_tracks', 'events'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
