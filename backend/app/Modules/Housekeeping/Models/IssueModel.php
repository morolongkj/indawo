<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class IssueModel extends TenantScopedModel { public const STATUSES=['open','acknowledged','resolved','cancelled']; protected $table='housekeeping_issues'; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','room_id','task_id','reported_by','category','description','severity','status','photo_path','resolved_at']; }
