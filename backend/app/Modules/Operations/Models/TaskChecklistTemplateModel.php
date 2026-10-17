<?php

namespace App\Modules\Operations\Models;

use App\Core\Models\TenantScopedModel;

class TaskChecklistTemplateModel extends TenantScopedModel
{
    protected $table = 'task_checklist_templates';
    protected array $jsonFields = ['steps'];
    protected $allowedFields = ['checklist_id', 'title', 'description', 'team_id', 'priority', 'offset_hours', 'steps', 'sort_order'];
}
