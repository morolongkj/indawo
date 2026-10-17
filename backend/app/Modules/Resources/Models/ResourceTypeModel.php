<?php

namespace App\Modules\Resources\Models;

use App\Core\Models\TenantScopedModel;

class ResourceTypeModel extends TenantScopedModel
{
    protected $table          = 'resource_types';
    protected $useSoftDeletes = true;
    protected array $jsonFields = ['custom_fields'];
    protected $allowedFields  = ['name', 'slug', 'description', 'icon', 'category', 'default_booking_mode', 'custom_fields', 'is_active', 'sort_order'];
}
