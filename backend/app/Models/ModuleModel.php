<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/** Platform-wide module catalog, synced from module manifests. */
class ModuleModel extends BaseModel
{
    protected $table          = 'modules';
    protected $primaryKey     = 'module_key';
    protected array $jsonFields = ['dependencies'];
    protected array $immutableFields = ['module_key'];
    protected $allowedFields  = ['name', 'description', 'is_core', 'dependencies', 'status', 'icon', 'sort_order'];

    public const STATUS_ACTIVE   = 'active';    // available to tenants
    public const STATUS_DISABLED = 'disabled';  // globally switched off by super admin
    public const STATUS_PLANNED  = 'planned';   // declared, not yet released
}
