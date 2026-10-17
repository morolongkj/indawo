<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\TenantScopedModel;

class InvoiceModel extends TenantScopedModel
{
    public const STATUSES = ['draft', 'issued', 'partially_paid', 'paid', 'overdue', 'cancelled', 'refunded'];
    /** Issued invoices that still expect money. */
    public const RECEIVABLE_STATUSES = ['issued', 'partially_paid', 'overdue'];

    protected $table = 'invoices';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'customer_id', 'booking_id', 'quotation_id', 'source_type', 'source_id', 'generation_key',
        'invoice_number', 'status', 'currency', 'issue_date', 'due_date', 'subtotal', 'discount_total', 'tax_total',
        'total', 'deposit_amount', 'amount_paid', 'amount_refunded', 'amount_credited', 'balance_due', 'notes', 'terms',
        'issued_at', 'paid_at', 'cancelled_at', 'cancellation_reason', 'created_by',
    ];
}
