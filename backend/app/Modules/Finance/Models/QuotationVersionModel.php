<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\TenantScopedModel;

/** Immutable snapshot of a quotation as it was sent to the customer. */
class QuotationVersionModel extends TenantScopedModel
{
    protected $table = 'quotation_versions';
    protected $useTimestamps = false;
    protected array $jsonFields = ['items'];
    protected $allowedFields = [
        'quotation_id', 'version', 'subtotal', 'discount_total', 'tax_total', 'total', 'valid_until', 'items', 'notes',
        'terms', 'change_note', 'created_by', 'created_at',
    ];
}
