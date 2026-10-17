<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\TenantScopedModel;

class InvoiceItemModel extends TenantScopedModel
{
    protected $table = 'invoice_items';
    protected array $jsonFields = ['metadata'];
    protected $allowedFields = ['invoice_id', 'item_type', 'reference_type', 'reference_id', 'description', 'detail', 'quantity', 'unit', 'unit_price', 'discount', 'tax_rate', 'tax', 'subtotal', 'total', 'sort_order', 'metadata'];
}
