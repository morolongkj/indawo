<?php

namespace App\Models;

use App\Core\Models\BaseModel;

class PlanModuleModel extends BaseModel
{
    protected $table         = 'subscription_plan_modules';
    protected $useTimestamps = false;
    protected $allowedFields = ['plan_id', 'module_key'];
}
