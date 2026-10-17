<?php

namespace App\Modules\Resources\Models;

use App\Core\Models\TenantScopedModel;

class PriceRuleModel extends TenantScopedModel
{
    protected $table          = 'resource_price_rules';
    protected array $jsonFields = ['days_of_week'];
    protected $allowedFields  = ['resource_id', 'name', 'rule_type', 'value', 'days_of_week', 'starts_on', 'ends_on', 'priority', 'is_active'];
}
