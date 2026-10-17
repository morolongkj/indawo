<?php

namespace App\Modules\Resources\Models;

use App\Core\Models\TenantScopedModel;

class ResourceAmenityModel extends TenantScopedModel
{
    protected $table         = 'resource_amenities';
    protected $useTimestamps = false;
    protected $allowedFields = ['resource_id', 'amenity_id'];
}
