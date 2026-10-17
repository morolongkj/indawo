<?php

namespace App\Modules\Events\Models;

use App\Core\Models\TenantScopedModel;

class EventSessionModel extends TenantScopedModel
{
    public const TYPES = ['session', 'keynote', 'workshop', 'panel', 'break', 'meal', 'networking', 'ceremony', 'other'];

    protected $table = 'event_sessions';
    protected array $jsonFields = ['speaker_ids'];
    protected $allowedFields = ['event_id', 'track_id', 'resource_id', 'title', 'description', 'session_type', 'starts_at', 'ends_at', 'room', 'speaker_ids', 'sort_order'];
}
