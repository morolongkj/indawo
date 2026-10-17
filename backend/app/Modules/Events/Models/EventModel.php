<?php

namespace App\Modules\Events\Models;

use App\Core\Models\TenantScopedModel;

class EventModel extends TenantScopedModel
{
    public const STATUSES = ['draft', 'published', 'registration_open', 'sold_out', 'in_progress', 'completed', 'cancelled'];
    public const TYPES = ['conference', 'workshop', 'seminar', 'wedding', 'concert', 'festival', 'exhibition', 'sports', 'party', 'other'];
    public const VISIBILITIES = ['public', 'unlisted', 'private'];
    /** Statuses that may be shown to the public (with public/unlisted visibility). */
    public const PUBLIC_STATUSES = ['published', 'registration_open', 'sold_out', 'in_progress'];

    protected $table = 'events';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected $allowedFields = [
        'branch_id', 'customer_id', 'booking_id', 'venue_resource_id', 'slug', 'name', 'summary', 'description', 'event_type',
        'status', 'visibility', 'starts_at', 'ends_at', 'venue_name', 'city', 'capacity', 'cover_image_path',
        'registration_opens_at', 'registration_closes_at', 'published_at', 'cancelled_at', 'cancellation_reason', 'created_by',
    ];
}
