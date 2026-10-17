<?php

namespace App\Modules\Payments\Models;

use App\Core\Models\TenantScopedModel;

class PaymentAllocationModel extends TenantScopedModel
{
    protected $table = 'payment_allocations';
    protected $useTimestamps = false;
    protected $allowedFields = ['payment_id', 'invoice_id', 'amount', 'created_by', 'created_at'];
}
