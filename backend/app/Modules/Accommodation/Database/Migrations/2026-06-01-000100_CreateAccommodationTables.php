<?php

namespace App\Modules\Accommodation\Database\Migrations;

use App\Core\Database\Migration;

class CreateAccommodationTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'inventory_resource_id'=>$this->uuid(), 'name'=>$this->string(120), 'code'=>$this->string(30), 'description'=>$this->text(), 'maximum_adults'=>$this->int(false,2), 'maximum_children'=>$this->int(false,0), 'maximum_occupancy'=>$this->int(false,2), 'base_rate'=>$this->decimal(), 'currency'=>$this->string(3), 'bed_configuration'=>$this->json(), 'default_check_in_time'=>$this->string(5,false,'14:00'), 'default_check_out_time'=>$this->string(5,false,'10:00'), 'minimum_stay_nights'=>$this->int(false,1), 'maximum_stay_nights'=>$this->int(), 'status'=>$this->string(20,false,'active'), ...$this->timestamps(true)]);
        $this->forge->addPrimaryKey('id'); $this->forge->addUniqueKey(['tenant_id','code']); $this->forge->addUniqueKey('inventory_resource_id'); $this->forge->addKey(['tenant_id','branch_id','status']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('inventory_resource_id','resources','id','RESTRICT','CASCADE'); $this->createTable('accommodation_room_types');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(), 'resource_id'=>$this->uuid(), 'room_type_id'=>$this->uuid(), 'room_number'=>$this->string(30), 'floor'=>$this->string(30,true), 'status'=>$this->string(30,false,'available'), 'notes'=>$this->text(), ...$this->timestamps(true)]);
        $this->forge->addPrimaryKey('id'); $this->forge->addUniqueKey(['tenant_id','branch_id','room_number']); $this->forge->addUniqueKey('resource_id'); $this->forge->addKey(['tenant_id','room_type_id','status']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('resource_id','resources','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('room_type_id','accommodation_room_types','id','RESTRICT','CASCADE'); $this->createTable('accommodation_rooms');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'branch_id'=>$this->uuid(true), 'name'=>$this->string(120), 'code'=>$this->string(30), 'description'=>$this->text(), 'meal_plan'=>$this->string(30,false,'room_only'), 'cancellation_policy_text'=>$this->text(), 'refundable'=>$this->bool(true), 'minimum_stay_nights'=>$this->int(), 'maximum_stay_nights'=>$this->int(), 'active'=>$this->bool(true), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addUniqueKey(['tenant_id','code']); $this->forge->addKey(['tenant_id','active']); $this->tenantForeignKey(); $this->forge->addForeignKey('branch_id','branches','id','CASCADE','CASCADE'); $this->createTable('accommodation_rate_plans');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'room_type_id'=>$this->uuid(), 'rate_plan_id'=>$this->uuid(), 'name'=>$this->string(120), 'start_date'=>['type'=>'DATE','null'=>true], 'end_date'=>['type'=>'DATE','null'=>true], 'days_of_week'=>$this->json(), 'amount'=>$this->decimal(), 'extra_adult_amount'=>$this->decimal(12,2,true), 'extra_child_amount'=>$this->decimal(12,2,true), 'minimum_stay_nights'=>$this->int(), 'rate_kind'=>$this->string(20,false,'seasonal'), 'active'=>$this->bool(true), 'priority'=>$this->int(false,0), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','room_type_id','rate_plan_id','active']); $this->tenantForeignKey(); $this->forge->addForeignKey('room_type_id','accommodation_room_types','id','CASCADE','CASCADE'); $this->forge->addForeignKey('rate_plan_id','accommodation_rate_plans','id','CASCADE','CASCADE'); $this->createTable('accommodation_rates');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'booking_id'=>$this->uuid(), 'customer_id'=>$this->uuid(), 'branch_id'=>$this->uuid(), 'check_in_date'=>['type'=>'DATE','null'=>false], 'check_out_date'=>['type'=>'DATE','null'=>false], 'number_of_nights'=>$this->int(false), 'adults'=>$this->int(false,1), 'children'=>$this->int(false,0), 'status'=>$this->string(30,false,'reserved'), 'group_name'=>$this->string(191,true), 'estimated_arrival_time'=>$this->string(5,true), 'actual_check_in_at'=>$this->datetime(), 'actual_check_out_at'=>$this->datetime(), 'special_requests'=>$this->text(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addUniqueKey('booking_id'); $this->forge->addKey(['tenant_id','branch_id','status','check_in_date']); $this->tenantForeignKey(); $this->forge->addForeignKey('booking_id','bookings','id','CASCADE','CASCADE'); $this->forge->addForeignKey('customer_id','customers','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('branch_id','branches','id','RESTRICT','CASCADE'); $this->createTable('accommodation_stays');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'stay_id'=>$this->uuid(), 'room_type_id'=>$this->uuid(), 'rate_plan_id'=>$this->uuid(), 'quantity'=>$this->int(false,1), 'adults'=>$this->int(false,1), 'children'=>$this->int(false,0), 'unit_price'=>$this->decimal(), 'room_total'=>$this->decimal(), 'pricing_snapshot'=>$this->json(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','stay_id']); $this->tenantForeignKey(); $this->forge->addForeignKey('stay_id','accommodation_stays','id','CASCADE','CASCADE'); $this->forge->addForeignKey('room_type_id','accommodation_room_types','id','RESTRICT','CASCADE'); $this->forge->addForeignKey('rate_plan_id','accommodation_rate_plans','id','RESTRICT','CASCADE'); $this->createTable('accommodation_stay_rooms');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'stay_id'=>$this->uuid(), 'stay_room_id'=>$this->uuid(), 'room_id'=>$this->uuid(), 'allocated_at'=>$this->datetime(false), 'released_at'=>$this->datetime(), 'notes'=>$this->text(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','stay_id','released_at']); $this->forge->addKey(['tenant_id','room_id','released_at']); $this->tenantForeignKey(); $this->forge->addForeignKey('stay_id','accommodation_stays','id','CASCADE','CASCADE'); $this->forge->addForeignKey('stay_room_id','accommodation_stay_rooms','id','CASCADE','CASCADE'); $this->forge->addForeignKey('room_id','accommodation_rooms','id','RESTRICT','CASCADE'); $this->createTable('accommodation_room_allocations');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'stay_id'=>$this->uuid(), 'first_name'=>$this->string(100), 'last_name'=>$this->string(100), 'email'=>$this->string(191,true), 'phone'=>$this->string(50,true), 'guest_type'=>$this->string(10,false,'adult'), 'date_of_birth'=>['type'=>'DATE','null'=>true], 'nationality'=>$this->string(80,true), 'id_type'=>$this->string(50,true), 'id_number'=>$this->string(100,true), 'is_primary_guest'=>$this->bool(), 'notes'=>$this->text(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','stay_id']); $this->tenantForeignKey(); $this->forge->addForeignKey('stay_id','accommodation_stays','id','CASCADE','CASCADE'); $this->createTable('accommodation_guests');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'name'=>$this->string(120), 'description'=>$this->text(), 'pricing_type'=>$this->string(30), 'price'=>$this->decimal(), 'active'=>$this->bool(true), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addUniqueKey(['tenant_id','name']); $this->tenantForeignKey(); $this->createTable('accommodation_extras');

        $this->forge->addField([...$this->idColumn(), ...$this->tenantColumn(), 'stay_id'=>$this->uuid(), 'extra_id'=>$this->uuid(), 'quantity'=>$this->int(false,1), 'unit_price'=>$this->decimal(), 'nights'=>$this->int(), 'persons'=>$this->int(), 'total'=>$this->decimal(), ...$this->timestamps()]);
        $this->forge->addPrimaryKey('id'); $this->forge->addKey(['tenant_id','stay_id']); $this->tenantForeignKey(); $this->forge->addForeignKey('stay_id','accommodation_stays','id','CASCADE','CASCADE'); $this->forge->addForeignKey('extra_id','accommodation_extras','id','RESTRICT','CASCADE'); $this->createTable('accommodation_stay_extras');
    }

    public function down(): void
    {
        foreach (['accommodation_stay_extras','accommodation_extras','accommodation_guests','accommodation_room_allocations','accommodation_stay_rooms','accommodation_stays','accommodation_rates','accommodation_rate_plans','accommodation_rooms','accommodation_room_types'] as $table) $this->forge->dropTable($table,true);
    }
}
