<?php

namespace App\Modules\Resources\Models;

use App\Core\Models\TenantScopedModel;

class ClosureModel extends TenantScopedModel
{
    protected $table         = 'resource_closures';
    protected $allowedFields = ['resource_id', 'branch_id', 'type', 'title', 'starts_at', 'ends_at', 'quantity', 'notes', 'created_by'];

    public const TYPES = ['blackout', 'maintenance', 'closure'];
}
