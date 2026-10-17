<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class TaskModel extends TenantScopedModel { public const STATUSES=['pending','assigned','in_progress','completed','inspected','cancelled','blocked']; public const TYPES=['checkout_clean','stayover_clean','deep_clean','inspection','turndown','maintenance_followup','custom']; public const PRIORITIES=['low','normal','high','urgent']; protected $table='housekeeping_tasks'; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','room_id','stay_id','task_type','priority','status','assigned_to','scheduled_for','started_at','completed_at','inspected_at','inspected_by','notes','created_by']; }
