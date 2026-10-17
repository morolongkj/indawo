<?php

namespace App\Modules\Ticketing\Models;

use App\Core\Models\TenantScopedModel;

class TicketTypeModel extends TenantScopedModel
{
    public const KINDS = ['general', 'vip', 'student', 'early_bird', 'complimentary', 'group', 'other'];
    public const STATUSES = ['active', 'hidden', 'closed'];

    protected $table = 'ticket_types';
    protected $allowedFields = [
        'event_id', 'name', 'description', 'kind', 'price', 'currency', 'capacity', 'sold_count', 'sale_starts_at', 'sale_ends_at',
        'max_per_order', 'max_per_customer', 'status', 'sort_order',
    ];
}
