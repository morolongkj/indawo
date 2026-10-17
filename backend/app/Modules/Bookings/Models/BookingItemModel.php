<?php

namespace App\Modules\Bookings\Models;

use App\Core\Models\TenantScopedModel;

class BookingItemModel extends TenantScopedModel
{
    protected $table = 'booking_items';
    protected ?string $branchColumn = 'branch_id';
    protected array $jsonFields = ['pricing_snapshot'];
    protected $allowedFields = [
        'booking_id', 'branch_id', 'resource_id', 'description', 'quantity', 'booking_mode', 'start_datetime',
        'end_datetime', 'check_in_date', 'check_out_date', 'pricing_unit', 'unit_price', 'subtotal', 'discount',
        'tax', 'total', 'pricing_snapshot', 'notes',
    ];
}
