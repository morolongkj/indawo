<?php

namespace App\Modules\Events\Models;

use App\Core\Models\TenantScopedModel;

class EventSpeakerModel extends TenantScopedModel
{
    protected $table = 'event_speakers';
    protected $allowedFields = ['event_id', 'name', 'title', 'organisation', 'bio', 'sort_order'];
}
