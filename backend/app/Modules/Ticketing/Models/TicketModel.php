<?php

namespace App\Modules\Ticketing\Models;

use App\Core\Models\TenantScopedModel;

class TicketModel extends TenantScopedModel
{
    public const STATUSES = ['reserved', 'paid', 'issued', 'checked_in', 'cancelled', 'refunded'];
    /** Tickets that still consume event capacity. */
    public const LIVE_STATUSES = ['reserved', 'paid', 'issued', 'checked_in'];

    protected $table = 'tickets';
    protected $allowedFields = [
        'order_id', 'event_id', 'ticket_type_id', 'customer_id', 'ticket_number', 'code', 'status', 'price', 'attendee_name',
        'attendee_email', 'issued_at', 'checked_in_at', 'checked_in_by', 'cancelled_at',
    ];
}
