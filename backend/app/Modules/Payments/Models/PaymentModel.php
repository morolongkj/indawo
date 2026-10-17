<?php

namespace App\Modules\Payments\Models;

use App\Core\Models\TenantScopedModel;

class PaymentModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'awaiting_review', 'completed', 'rejected', 'failed', 'cancelled', 'partially_refunded', 'refunded'];
    /** Money has actually been received. */
    public const SETTLED_STATUSES = ['completed', 'partially_refunded', 'refunded'];

    protected $table = 'payments';
    protected ?string $branchColumn = 'branch_id';
    protected array $jsonFields = ['provider_data'];
    protected $allowedFields = [
        'branch_id', 'customer_id', 'invoice_id', 'payment_number', 'provider', 'status', 'amount', 'amount_allocated',
        'amount_refunded', 'currency', 'channel', 'external_reference', 'provider_reference', 'provider_data', 'idempotency_key',
        'received_at', 'proof_path', 'proof_name', 'proof_mime', 'proof_size', 'proof_uploaded_at', 'reviewed_by', 'reviewed_at',
        'rejection_reason', 'notes', 'created_by',
    ];
}
