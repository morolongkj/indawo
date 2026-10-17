<?php

namespace App\Modules\Users\Models;

use App\Core\Models\TenantScopedModel;

class RoleModel extends TenantScopedModel
{
    protected $table         = 'roles';
    protected $allowedFields = ['name', 'slug', 'description', 'is_system'];
}
