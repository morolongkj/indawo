<?php

namespace App\Models;

use App\Core\Models\TenantScopedModel;

class TenantModuleModel extends TenantScopedModel
{
    protected $table          = 'tenant_modules';
    protected array $jsonFields = ['configuration'];
    protected $allowedFields  = ['module_key', 'enabled', 'plan_override', 'enabled_at', 'disabled_at', 'configuration'];
}
