<?php

namespace App\Modules\Catering\Models;

use App\Core\Models\TenantScopedModel;

class CateringOrderModel extends TenantScopedModel
{
    public const STATUSES = ['draft', 'confirmed', 'in_preparation', 'completed', 'cancelled'];
    /** Orders that are commercially committed (invoiced, on the kitchen schedule). */
    public const COMMITTED = ['confirmed', 'in_preparation', 'completed'];

    protected $table = 'catering_orders';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'customer_id', 'booking_id', 'event_id', 'order_number', 'title', 'status', 'guest_count', 'currency', 'total',
        'notes', 'kitchen_notes', 'confirmed_at', 'cancelled_at', 'created_by', 'source',
    ];

    /** internal = created by staff; public_package = requested with a public package booking. */
    public const SOURCES = ['internal', 'public_package'];
}
