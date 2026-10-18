<?php

namespace App\Models;

use App\Core\Models\TenantScopedModel;

/** Custom domains (e.g. bookings.mylodge.co.ls) mapped to a tenant after DNS verification. */
class TenantDomainModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'verified', 'failed'];

    protected $table         = 'tenant_domains';
    protected $allowedFields = ['domain', 'is_primary', 'verified_at', 'status', 'verification_token', 'last_checked_at', 'failure_reason'];
}
