<?php

namespace App\Modules\Payments\Models;

use App\Core\Models\TenantScopedModel;

class ReceiptModel extends TenantScopedModel
{
    protected $table = 'receipts';
    protected ?string $branchColumn = 'branch_id';
    protected array $jsonFields = ['snapshot'];
    protected $allowedFields = ['branch_id', 'payment_id', 'invoice_id', 'customer_id', 'receipt_number', 'amount', 'currency', 'balance_after', 'snapshot', 'issued_at'];
}
