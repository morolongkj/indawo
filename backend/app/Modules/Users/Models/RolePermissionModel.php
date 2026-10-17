<?php

namespace App\Modules\Users\Models;

use App\Core\Models\TenantScopedModel;

class RolePermissionModel extends TenantScopedModel
{
    protected $table         = 'role_permissions';
    protected $useTimestamps = false;
    protected $allowedFields = ['role_id', 'permission_key'];
}
