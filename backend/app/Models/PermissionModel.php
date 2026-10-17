<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/** Global permission catalog, synced from module manifests. */
class PermissionModel extends BaseModel
{
    protected $table         = 'permissions';
    protected $primaryKey    = 'permission_key';
    protected array $immutableFields = ['permission_key'];
    protected $allowedFields = ['module_key', 'description', 'group_name'];
}
