<?php

namespace App\Modules\Ticketing\Models;

use App\Core\Models\TenantScopedModel;

/** Append-only log of every scan attempt, valid or not. */
class TicketCheckinModel extends TenantScopedModel
{
    public const RESULTS = ['valid', 'already_used', 'invalid', 'cancelled', 'wrong_event', 'not_paid'];

    protected $table = 'ticket_checkins';
    protected $useTimestamps = false;
    protected $allowedFields = ['event_id', 'ticket_id', 'result', 'gate', 'scanned_by', 'scanned_at'];
}
