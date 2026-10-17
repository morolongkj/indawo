<?php

namespace App\Models;

use App\Core\Models\TenantScopedModel;

class TenantSubscriptionModel extends TenantScopedModel
{
    protected $table          = 'tenant_subscriptions';
    protected array $jsonFields = ['limit_overrides'];
    protected $allowedFields  = [
        'plan_id', 'status', 'billing_cycle', 'starts_at', 'trial_ends_at', 'current_period_end',
        'ends_at', 'cancelled_at', 'limit_overrides', 'notes',
    ];

    /** Subscription statuses that grant module entitlements. */
    public const CURRENT_STATUSES = ['trialing', 'active', 'past_due'];

    public function current(): ?array
    {
        return $this->whereIn('status', self::CURRENT_STATUSES)->orderBy('created_at', 'desc')->first();
    }
}
