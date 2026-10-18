<?php

namespace App\Modules\Bookings\Models;

use App\Core\Models\TenantScopedModel;

class BookingModel extends TenantScopedModel
{
    public const STATUSES = ['draft', 'pending', 'quotation_sent', 'awaiting_payment', 'confirmed', 'checked_in', 'in_progress', 'completed', 'cancelled', 'no_show'];
    public const SOURCES = ['internal', 'walk_in', 'phone', 'public_booking_page', 'marketplace', 'api'];
    public const OCCUPYING_STATUSES = ['pending', 'quotation_sent', 'awaiting_payment', 'confirmed', 'checked_in', 'in_progress'];

    protected $table = 'bookings';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'customer_id', 'booking_number', 'title', 'status', 'source', 'currency', 'attendee_count',
        'starts_at', 'ends_at', 'subtotal', 'discount', 'tax', 'total', 'deposit_required', 'hold_expires_at',
        'notes', 'internal_notes', 'created_by', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'series_id', 'series_index',
    ];
}
