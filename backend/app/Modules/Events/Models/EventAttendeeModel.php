<?php

namespace App\Modules\Events\Models;

use App\Core\Models\TenantScopedModel;

class EventAttendeeModel extends TenantScopedModel
{
    public const STATUSES = ['registered', 'checked_in', 'cancelled'];

    protected $table = 'event_attendees';
    protected $allowedFields = [
        'event_id', 'customer_id', 'ticket_id', 'name', 'email', 'phone', 'organisation', 'status', 'source',
        'dietary_requirements', 'notes', 'checked_in_at',
    ];
}
