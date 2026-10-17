<?php

namespace App\Modules\Operations\Models;

use App\Core\Models\TenantScopedModel;

class TaskChecklistItemModel extends TenantScopedModel
{
    protected $table = 'task_checklist_items';
    protected $allowedFields = ['task_id', 'label', 'is_required', 'is_completed', 'completed_by', 'completed_at', 'sort_order'];
}
