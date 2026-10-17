<?php

namespace App\Models;

use App\Core\Models\TenantScopedModel;

/** Future custom domains (e.g. bookings.mylodge.co.ls) mapped to a tenant. */
class TenantDomainModel extends TenantScopedModel
{
    protected $table         = 'tenant_domains';
    protected $allowedFields = ['domain', 'is_primary', 'verified_at'];
}
