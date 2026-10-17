<?php

namespace App\Modules\Notifications\Channels;

/** Placeholder provider slot for SMS / push / WhatsApp until a gateway is configured. */
final class UnconfiguredChannel implements NotificationChannel
{
    public function __construct(private readonly string $key)
    {
    }

    public function key(): string { return $this->key; }

    public function isConfigured(): bool { return false; }

    public function deliver(array $message, array $tenant): array
    {
        return ['status' => 'skipped', 'error' => strtoupper($this->key) . ' provider not configured.'];
    }
}
