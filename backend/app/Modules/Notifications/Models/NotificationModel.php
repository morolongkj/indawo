<?php

namespace App\Modules\Notifications\Models;

use App\Core\Models\TenantScopedModel;

class NotificationModel extends TenantScopedModel
{
    protected $table = 'notifications';
    protected $useTimestamps = false;
    protected $allowedFields = ['user_id', 'customer_id', 'event_key', 'title', 'body', 'link', 'entity_type', 'entity_id', 'read_at', 'created_at'];
}
