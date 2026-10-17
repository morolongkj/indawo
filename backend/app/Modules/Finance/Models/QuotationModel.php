<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\TenantScopedModel;

class QuotationModel extends TenantScopedModel
{
    public const STATUSES = ['draft', 'sent', 'viewed', 'accepted', 'rejected', 'expired', 'converted', 'cancelled'];
    /** States in which the customer may still act on the quotation. */
    public const OPEN_STATUSES = ['sent', 'viewed'];

    protected $table = 'quotations';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'customer_id', 'booking_id', 'event_id', 'quotation_number', 'title', 'status', 'current_version',
        'currency', 'issue_date', 'valid_until', 'subtotal', 'discount_total', 'tax_total', 'total', 'notes', 'terms',
        'sent_at', 'viewed_at', 'accepted_at', 'accepted_by', 'rejected_at', 'rejection_reason', 'converted_at',
        'invoice_id', 'cancelled_at', 'created_by',
    ];
}
