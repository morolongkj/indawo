<?php

namespace App\Models;

use App\Core\Models\TenantScopedModel;

class SubscriptionPaymentModel extends TenantScopedModel
{
    protected $table = 'subscription_payments';
    protected $allowedFields = [
        'subscription_id', 'plan_id', 'amount', 'currency', 'billing_cycle', 'period_start', 'period_end', 'method', 'reference',
        'received_at', 'recorded_by', 'notes',
    ];
}
