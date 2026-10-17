<?php

namespace App\Modules\Catering\Models;

use App\Core\Models\TenantScopedModel;

class MenuItemModel extends TenantScopedModel
{
    protected $table = 'menu_items';
    protected array $jsonFields = ['dietary_tags'];
    protected $allowedFields = ['menu_id', 'name', 'description', 'dietary_tags', 'sort_order', 'active'];
}
