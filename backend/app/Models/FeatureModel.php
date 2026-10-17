<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/** Feature flag catalog (small options inside modules), synced from manifests. */
class FeatureModel extends BaseModel
{
    protected $table         = 'features';
    protected $primaryKey    = 'feature_key';
    protected array $immutableFields = ['feature_key'];
    protected $allowedFields = ['module_key', 'name', 'description', 'default_enabled'];
}
