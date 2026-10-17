<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class RoomStatusModel extends TenantScopedModel { public const STATUSES=['clean','dirty','cleaning','needs_inspection','inspected','out_of_service']; protected $table='housekeeping_room_statuses'; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','room_id','status','last_cleaned_at','last_cleaned_by','last_inspected_at','last_inspected_by','notes']; }
