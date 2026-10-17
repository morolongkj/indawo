<?php

namespace App\Modules\Catering\Models;

use App\Core\Models\TenantScopedModel;

class MenuModel extends TenantScopedModel
{
    public const MEAL_TYPES = ['breakfast', 'morning_tea', 'lunch', 'afternoon_tea', 'dinner', 'cocktail', 'custom'];

    protected $table = 'menus';
    protected $useSoftDeletes = true;
    protected $allowedFields = ['name', 'description', 'meal_type', 'active'];
}
