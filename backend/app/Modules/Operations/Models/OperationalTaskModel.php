<?php

namespace App\Modules\Operations\Models;

use App\Core\Models\TenantScopedModel;

class OperationalTaskModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'assigned', 'in_progress', 'completed', 'blocked', 'cancelled'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const OPEN = ['pending', 'assigned', 'in_progress', 'blocked'];

    protected $table = 'operational_tasks';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'title', 'description', 'team_id', 'assigned_to', 'booking_id', 'event_id', 'checklist_template_id', 'generation_key',
        'priority', 'status', 'due_at', 'started_at', 'completed_at', 'blocked_reason', 'created_by',
    ];
}
