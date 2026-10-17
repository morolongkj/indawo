<?php

namespace App\Modules\Catering\Models;

use App\Core\Models\TenantScopedModel;

class MealPackageModel extends TenantScopedModel
{
    public const PRICING_TYPES = ['fixed', 'per_person', 'per_serving', 'per_day', 'custom'];

    protected $table = 'meal_packages';
    protected $useSoftDeletes = true;
    protected $allowedFields = ['menu_id', 'name', 'description', 'meal_type', 'pricing_type', 'price', 'currency', 'minimum_quantity', 'active'];
}
