<?php

namespace App\Modules\Operations\Models;

use App\Core\Models\TenantScopedModel;

class TaskChecklistModel extends TenantScopedModel
{
    public const TRIGGERS = ['manual', 'booking_confirmed', 'event_published'];

    protected $table = 'task_checklists';
    protected $allowedFields = ['name', 'description', 'trigger', 'event_type', 'active'];
}
