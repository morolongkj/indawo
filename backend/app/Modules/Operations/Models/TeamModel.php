<?php

namespace App\Modules\Operations\Models;

use App\Core\Models\TenantScopedModel;

class TeamModel extends TenantScopedModel
{
    protected $table = 'teams';
    protected $allowedFields = ['branch_id', 'name', 'description', 'color', 'active'];
}
