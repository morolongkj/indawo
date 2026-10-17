<?php

namespace App\Modules\Notifications\Database\Migrations;

use App\Core\Database\Migration;

class CreateNotificationTables extends Migration
{
    public function up(): void
    {
        // Tenant overrides of the built-in templates.
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'event_key' => $this->string(60), 'channel' => $this->string(20), 'subject' => $this->string(191, true),
            'body' => $this->text(false), 'active' => $this->bool(true), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'event_key', 'channel']);
        $this->tenantForeignKey();
        $this->createTable('notification_templates');

        // In-app inbox for staff users and portal customers.
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'user_id' => $this->uuid(true), 'customer_id' => $this->uuid(true), 'event_key' => $this->string(60),
            'title' => $this->string(191), 'body' => $this->text(), 'link' => $this->string(255, true),
            'entity_type' => $this->string(40, true), 'entity_id' => $this->uuid(true), 'read_at' => $this->datetime(),
            'created_at' => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'user_id', 'read_at', 'created_at']);
        $this->forge->addKey(['tenant_id', 'customer_id', 'created_at']);
        $this->tenantForeignKey();
        $this->createTable('notifications');

        // Communication history / outbound queue (no secrets, no tokens).
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'channel' => $this->string(20), 'event_key' => $this->string(60), 'recipient' => $this->string(191),
            'recipient_type' => $this->string(20), 'recipient_id' => $this->uuid(true), 'subject' => $this->string(191, true),
            'body' => $this->text(), 'status' => $this->string(20, false, 'queued'), 'attempts' => $this->int(false, 0),
            'entity_type' => $this->string(40, true), 'entity_id' => $this->uuid(true), 'sent_at' => $this->datetime(),
            'failure_reason' => $this->string(500, true), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['status', 'created_at']);
        $this->forge->addKey(['tenant_id', 'recipient_id', 'created_at']);
        $this->forge->addKey(['tenant_id', 'entity_type', 'entity_id']);
        $this->tenantForeignKey();
        $this->createTable('notification_messages');
    }

    public function down(): void
    {
        foreach (['notification_messages', 'notifications', 'notification_templates'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
