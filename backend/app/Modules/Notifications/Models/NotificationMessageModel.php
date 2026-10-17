<?php

namespace App\Modules\Notifications\Models;

use App\Core\Models\TenantScopedModel;

class NotificationMessageModel extends TenantScopedModel
{
    public const STATUSES = ['queued', 'sent', 'failed', 'skipped'];

    protected $table = 'notification_messages';
    protected $allowedFields = [
        'channel', 'event_key', 'recipient', 'recipient_type', 'recipient_id', 'subject', 'body', 'status', 'attempts',
        'entity_type', 'entity_id', 'sent_at', 'failure_reason',
    ];
}
