<?php

namespace App\Modules\Notifications\Channels;

/**
 * Outbound delivery channel. in_app and email are implemented; SMS, push
 * and WhatsApp ship as provider slots that report "not configured" until a
 * gateway is plugged in through the 'notifications.channels' extension point.
 */
interface NotificationChannel
{
    public function key(): string;

    public function isConfigured(): bool;

    /** @return array{status:'sent'|'failed'|'skipped', error:?string} */
    public function deliver(array $message, array $tenant): array;
}
