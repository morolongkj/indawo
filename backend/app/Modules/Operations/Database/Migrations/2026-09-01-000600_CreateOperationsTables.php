<?php

namespace App\Modules\Operations\Database\Migrations;

use App\Core\Database\Migration;

class CreateOperationsTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'branch_id' => $this->uuid(true), 'name' => $this->string(120), 'description' => $this->string(500, true),
            'color' => $this->string(7, true), 'active' => $this->bool(true), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'active']);
        $this->tenantForeignKey();
        $this->createTable('teams');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'team_id' => $this->uuid(), 'user_id' => $this->uuid(), 'created_at' => $this->datetime()]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'team_id', 'user_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('team_members');

        // Reusable task checklists: a template is a named set of tasks generated for a booking or event.
        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'name' => $this->string(150), 'description' => $this->string(500, true), 'trigger' => $this->string(30, false, 'manual'),
            'event_type' => $this->string(30, true), 'active' => $this->bool(true), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'trigger', 'active']);
        $this->tenantForeignKey();
        $this->createTable('task_checklists');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'checklist_id' => $this->uuid(), 'title' => $this->string(191), 'description' => $this->string(500, true),
            'team_id' => $this->uuid(true), 'priority' => $this->string(10, false, 'normal'), 'offset_hours' => $this->int(false, 0),
            'steps' => $this->json(), 'sort_order' => $this->int(false, 0), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'checklist_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('checklist_id', 'task_checklists', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('task_checklist_templates');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'branch_id' => $this->uuid(), 'title' => $this->string(191), 'description' => $this->text(),
            'team_id' => $this->uuid(true), 'assigned_to' => $this->uuid(true), 'booking_id' => $this->uuid(true), 'event_id' => $this->uuid(true),
            'checklist_template_id' => $this->uuid(true), 'generation_key' => $this->string(120, true),
            'priority' => $this->string(10, false, 'normal'), 'status' => $this->string(20, false, 'pending'), 'due_at' => $this->datetime(),
            'started_at' => $this->datetime(), 'completed_at' => $this->datetime(), 'blocked_reason' => $this->string(500, true),
            'created_by' => $this->uuid(true), ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'generation_key']);
        $this->forge->addKey(['tenant_id', 'branch_id', 'status', 'due_at']);
        $this->forge->addKey(['tenant_id', 'assigned_to', 'status']);
        $this->forge->addKey(['tenant_id', 'team_id', 'status']);
        $this->forge->addKey(['tenant_id', 'booking_id']);
        $this->forge->addKey(['tenant_id', 'event_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('branch_id', 'branches', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('operational_tasks');

        $this->forge->addField([
            ...$this->idColumn(), ...$this->tenantColumn(),
            'task_id' => $this->uuid(), 'label' => $this->string(191), 'is_required' => $this->bool(true), 'is_completed' => $this->bool(),
            'completed_by' => $this->uuid(true), 'completed_at' => $this->datetime(), 'sort_order' => $this->int(false, 0), ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'task_id']);
        $this->tenantForeignKey();
        $this->forge->addForeignKey('task_id', 'operational_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('task_checklist_items');
    }

    public function down(): void
    {
        foreach (['task_checklist_items', 'operational_tasks', 'task_checklist_templates', 'task_checklists', 'team_members', 'teams'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
