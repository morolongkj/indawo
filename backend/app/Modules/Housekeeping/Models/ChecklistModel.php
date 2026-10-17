<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class ChecklistModel extends TenantScopedModel { protected $table='housekeeping_checklists'; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','room_type_id','task_type','name','description','active']; }
