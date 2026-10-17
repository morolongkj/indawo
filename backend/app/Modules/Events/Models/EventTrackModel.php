<?php

namespace App\Modules\Events\Models;

use App\Core\Models\TenantScopedModel;

class EventTrackModel extends TenantScopedModel
{
    protected $table = 'event_tracks';
    protected $allowedFields = ['event_id', 'name', 'color', 'sort_order'];
}
