<?php

namespace App\Models;

use App\Core\Models\TenantScopedModel;

class TenantFeatureModel extends TenantScopedModel
{
    protected $table          = 'tenant_features';
    protected array $jsonFields = ['configuration'];
    protected $allowedFields  = ['feature_key', 'enabled', 'configuration'];
}
