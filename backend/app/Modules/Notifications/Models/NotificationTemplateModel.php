<?php

namespace App\Modules\Notifications\Models;

use App\Core\Models\TenantScopedModel;

class NotificationTemplateModel extends TenantScopedModel
{
    protected $table = 'notification_templates';
    protected $allowedFields = ['event_key', 'channel', 'subject', 'body', 'active'];
}
