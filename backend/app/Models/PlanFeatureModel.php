<?php

namespace App\Models;

use App\Core\Models\BaseModel;

class PlanFeatureModel extends BaseModel
{
    protected $table         = 'subscription_plan_features';
    protected $useTimestamps = false;
    protected $allowedFields = ['plan_id', 'feature_key', 'enabled'];
}
