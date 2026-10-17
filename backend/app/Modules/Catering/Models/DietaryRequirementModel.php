<?php

namespace App\Modules\Catering\Models;

use App\Core\Models\TenantScopedModel;

class DietaryRequirementModel extends TenantScopedModel
{
    /** Common requirements; free-text 'custom' entries carry their detail in notes. */
    public const COMMON = ['vegetarian', 'vegan', 'halal', 'kosher', 'gluten_free', 'dairy_free', 'nut_allergy', 'allergy', 'diabetic', 'custom'];

    protected $table = 'dietary_requirements';
    protected $allowedFields = ['order_id', 'order_item_id', 'requirement', 'quantity', 'notes'];
}
