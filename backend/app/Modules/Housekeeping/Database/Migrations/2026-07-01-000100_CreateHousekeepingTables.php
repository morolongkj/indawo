<?php

namespace App\Modules\Housekeeping\Database\Migrations;

use App\Core\Database\Migration;

class CreateHousekeepingTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'room_id'=>$this->uuid(), 'status'=>$this->string(30,false,'inspected'), 'last_cleaned_at'=>$this->datetime(), 'last_cleaned_by'=>$this->uuid(true), 'last_inspected_at'=>$this->datetime(), 'last_inspected_by'=>$this->uuid(true), 'notes'=>$this->text(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addUniqueKey(['tenant_id','room_id']); $this->forge->addKey(['tenant_id','branch_id','status']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('room_id','accommodation_rooms','id','CASCADE','CASCADE'); $this->forge->addForeignKey('last_cleaned_by','users','id','SET NULL','CASCADE'); $this->forge->addForeignKey('last_inspected_by','users','id','SET NULL','CASCADE'); $this->createTable('housekeeping_room_statuses');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'room_id'=>$this->uuid(), 'from_status'=>$this->string(30,true), 'to_status'=>$this->string(30), 'changed_by'=>$this->uuid(true), 'task_id'=>$this->uuid(true), 'notes'=>$this->text(), 'created_at'=>$this->datetime(false)]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','room_id','created_at']); $this->forge->addKey(['tenant_id','branch_id']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('room_id','accommodation_rooms','id','CASCADE','CASCADE'); $this->forge->addForeignKey('changed_by','users','id','SET NULL','CASCADE'); $this->createTable('housekeeping_room_status_history');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(true), 'room_type_id'=>$this->uuid(true), 'task_type'=>$this->string(40,true), 'name'=>$this->string(120), 'description'=>$this->text(), 'active'=>$this->bool(true), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','branch_id','active']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','CASCADE','CASCADE'); $this->forge->addForeignKey('room_type_id','accommodation_room_types','id','CASCADE','CASCADE'); $this->createTable('housekeeping_checklists');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'checklist_id'=>$this->uuid(), 'label'=>$this->string(191), 'is_required'=>$this->bool(true), 'sort_order'=>$this->int(false,0), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','checklist_id','sort_order']); $this->tenantForeignKey(); $this->forge->addForeignKey('checklist_id','housekeeping_checklists','id','CASCADE','CASCADE'); $this->createTable('housekeeping_checklist_items');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'room_id'=>$this->uuid(), 'stay_id'=>$this->uuid(true), 'task_type'=>$this->string(40), 'priority'=>$this->string(20,false,'normal'), 'status'=>$this->string(30,false,'pending'), 'assigned_to'=>$this->uuid(true), 'scheduled_for'=>$this->datetime(), 'started_at'=>$this->datetime(), 'completed_at'=>$this->datetime(), 'inspected_at'=>$this->datetime(), 'inspected_by'=>$this->uuid(true), 'notes'=>$this->text(), 'created_by'=>$this->uuid(true), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','branch_id','status','priority']); $this->forge->addKey(['tenant_id','assigned_to','status']); $this->forge->addKey(['tenant_id','stay_id','room_id','task_type']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('room_id','accommodation_rooms','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('stay_id','accommodation_stays','id','SET NULL','CASCADE'); $this->forge->addForeignKey('assigned_to','users','id','SET NULL','CASCADE'); $this->forge->addForeignKey('inspected_by','users','id','SET NULL','CASCADE'); $this->forge->addForeignKey('created_by','users','id','SET NULL','CASCADE'); $this->createTable('housekeeping_tasks');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'task_id'=>$this->uuid(), 'source_item_id'=>$this->uuid(true), 'label'=>$this->string(191), 'is_required'=>$this->bool(true), 'is_completed'=>$this->bool(), 'completed_at'=>$this->datetime(), 'completed_by'=>$this->uuid(true), 'sort_order'=>$this->int(false,0), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','task_id','sort_order']); $this->tenantForeignKey(); $this->forge->addForeignKey('task_id','housekeeping_tasks','id','CASCADE','CASCADE'); $this->forge->addForeignKey('completed_by','users','id','SET NULL','CASCADE'); $this->createTable('housekeeping_task_checklist_items');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'room_id'=>$this->uuid(), 'task_id'=>$this->uuid(true), 'reported_by'=>$this->uuid(true), 'category'=>$this->string(40), 'description'=>$this->text(false), 'severity'=>$this->string(20,false,'normal'), 'status'=>$this->string(30,false,'open'), 'photo_path'=>$this->string(500,true), 'resolved_at'=>$this->datetime(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','branch_id','status']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('room_id','accommodation_rooms','id','CASCADE','CASCADE'); $this->forge->addForeignKey('task_id','housekeeping_tasks','id','SET NULL','CASCADE'); $this->forge->addForeignKey('reported_by','users','id','SET NULL','CASCADE'); $this->createTable('housekeeping_issues');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'room_id'=>$this->uuid(), 'stay_id'=>$this->uuid(true), 'reported_by'=>$this->uuid(true), 'item_description'=>$this->text(false), 'found_at'=>$this->datetime(false), 'status'=>$this->string(30,false,'found'), 'guest_contacted_at'=>$this->datetime(), 'returned_at'=>$this->datetime(), 'notes'=>$this->text(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','branch_id','status']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('room_id','accommodation_rooms','id','CASCADE','CASCADE'); $this->forge->addForeignKey('stay_id','accommodation_stays','id','SET NULL','CASCADE'); $this->forge->addForeignKey('reported_by','users','id','SET NULL','CASCADE'); $this->createTable('housekeeping_lost_found');
    }

    public function down(): void
    {
        foreach (['housekeeping_lost_found','housekeeping_issues','housekeeping_task_checklist_items','housekeeping_tasks','housekeeping_checklist_items','housekeeping_checklists','housekeeping_room_status_history','housekeeping_room_statuses'] as $table) $this->forge->dropTable($table,true);
    }
}
