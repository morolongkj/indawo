<?php

namespace App\Modules\Resources\Models;

use App\Core\Models\TenantScopedModel;

class AmenityModel extends TenantScopedModel
{
    protected $table         = 'amenities';
    protected $allowedFields = ['name', 'icon'];
}
