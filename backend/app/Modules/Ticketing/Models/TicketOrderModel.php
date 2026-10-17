<?php

namespace App\Modules\Ticketing\Models;

use App\Core\Models\TenantScopedModel;

class TicketOrderModel extends TenantScopedModel
{
    public const STATUSES = ['reserved', 'paid', 'cancelled', 'expired', 'refunded'];

    protected $table = 'ticket_orders';
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'event_id', 'customer_id', 'invoice_id', 'order_number', 'status', 'source', 'quantity', 'total', 'currency',
        'buyer_name', 'buyer_email', 'buyer_phone', 'idempotency_key', 'reserved_until', 'paid_at', 'cancelled_at', 'created_by',
    ];
}
