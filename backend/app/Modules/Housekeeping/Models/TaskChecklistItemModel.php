<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class TaskChecklistItemModel extends TenantScopedModel { protected $table='housekeeping_task_checklist_items'; protected $allowedFields=['task_id','source_item_id','label','is_required','is_completed','completed_at','completed_by','sort_order']; }
