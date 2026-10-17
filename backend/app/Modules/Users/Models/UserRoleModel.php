<?php

namespace App\Modules\Users\Models;

use App\Core\Models\TenantScopedModel;

class UserRoleModel extends TenantScopedModel
{
    protected $table         = 'user_roles';
    protected $useTimestamps = false;
    protected $allowedFields = ['user_id', 'role_id'];
}
