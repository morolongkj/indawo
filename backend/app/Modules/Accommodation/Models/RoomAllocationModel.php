<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class RoomAllocationModel extends TenantScopedModel { protected $table='accommodation_room_allocations'; protected $allowedFields=['stay_id','stay_room_id','room_id','allocated_at','released_at','notes']; }
