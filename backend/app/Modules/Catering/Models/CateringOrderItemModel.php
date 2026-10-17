<?php

namespace App\Modules\Catering\Models;

use App\Core\Models\TenantScopedModel;

class CateringOrderItemModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'preparing', 'ready', 'served', 'cancelled'];

    protected $table = 'catering_order_items';
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'order_id', 'branch_id', 'meal_package_id', 'menu_id', 'meal_type', 'description', 'service_date', 'service_time', 'location',
        'quantity', 'days', 'pricing_type', 'unit_price', 'total', 'status', 'notes', 'sort_order',
    ];
}
