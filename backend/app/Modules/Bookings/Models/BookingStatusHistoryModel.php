<?php

namespace App\Modules\Bookings\Models;

use App\Core\Models\TenantScopedModel;

class BookingStatusHistoryModel extends TenantScopedModel
{
    protected $table = 'booking_status_history';
    protected $useTimestamps = false;
    protected $allowedFields = ['booking_id', 'from_status', 'to_status', 'reason', 'changed_by', 'created_at'];
}
