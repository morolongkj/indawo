<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class RoomStatusHistoryModel extends TenantScopedModel { protected $table='housekeeping_room_status_history'; protected $useTimestamps=false; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','room_id','from_status','to_status','changed_by','task_id','notes','created_at']; }
