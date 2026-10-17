<?php

namespace App\Modules\Operations\Models;

use App\Core\Models\TenantScopedModel;

class TeamMemberModel extends TenantScopedModel
{
    protected $table = 'team_members';
    protected $useTimestamps = false;
    protected $allowedFields = ['team_id', 'user_id', 'created_at'];
}
