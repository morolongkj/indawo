<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\TenantScopedModel;

class CreditNoteModel extends TenantScopedModel
{
    protected $table = 'credit_notes';
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'invoice_id', 'customer_id', 'credit_note_number', 'amount', 'currency', 'reason', 'status',
        'issued_at', 'created_by',
    ];
}
