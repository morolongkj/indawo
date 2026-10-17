<?php

namespace App\Modules\Marketplace\Models;

use App\Core\Models\TenantScopedModel;

class CommissionModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'earned', 'waived', 'settled', 'reversed'];

    protected $table = 'marketplace_commissions';
    protected $allowedFields = [
        'source_type', 'source_id', 'booking_id', 'reference', 'booking_source', 'gross_amount', 'commission_percentage', 'commission_amount',
        'platform_fee', 'currency', 'status', 'earned_at', 'settled_at', 'settlement_reference', 'notes',
    ];
}
