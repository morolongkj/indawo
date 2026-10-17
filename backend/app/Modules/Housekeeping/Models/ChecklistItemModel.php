<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class ChecklistItemModel extends TenantScopedModel { protected $table='housekeeping_checklist_items'; protected $allowedFields=['checklist_id','label','is_required','sort_order']; }
