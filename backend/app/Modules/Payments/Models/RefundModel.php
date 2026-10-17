<?php

namespace App\Modules\Payments\Models;

use App\Core\Models\TenantScopedModel;

class RefundModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'completed', 'failed'];

    protected $table = 'refunds';
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'payment_id', 'invoice_id', 'customer_id', 'refund_number', 'amount', 'currency', 'reason', 'status',
        'provider_reference', 'idempotency_key', 'processed_at', 'created_by',
    ];
}
