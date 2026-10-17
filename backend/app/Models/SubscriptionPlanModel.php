<?php

namespace App\Models;

use App\Core\Models\BaseModel;

class SubscriptionPlanModel extends BaseModel
{
    protected $table          = 'subscription_plans';
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'code', 'name', 'description', 'price_monthly', 'price_yearly', 'currency', 'trial_days',
        'max_users', 'max_branches', 'max_storage_mb', 'max_monthly_transactions',
        'is_public', 'is_active', 'sort_order',
    ];
}
