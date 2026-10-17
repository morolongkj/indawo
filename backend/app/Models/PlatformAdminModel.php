<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/** SaaS super administrators. Deliberately separate from tenant users. */
class PlatformAdminModel extends BaseModel
{
    protected $table          = 'platform_admins';
    protected $useSoftDeletes = true;
    protected $allowedFields  = ['name', 'email', 'password_hash', 'is_active', 'last_login_at'];
}
