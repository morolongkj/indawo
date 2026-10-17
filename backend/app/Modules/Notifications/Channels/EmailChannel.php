<?php

namespace App\Modules\Notifications\Channels;

use App\Core\Mail\Mailer;

final class EmailChannel implements NotificationChannel
{
    public function key(): string { return 'email'; }

    public function isConfigured(): bool { return true; }

    public function deliver(array $message, array $tenant): array
    {
        if (! filter_var($message['recipient'], FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'skipped', 'error' => 'No valid email address.'];
        }
        $html = view('emails/notification', ['tenant' => $tenant, 'subject' => $message['subject'], 'body' => $message['body']], ['saveData' => false]);
        $result = (new Mailer())->send($message['recipient'], (string) $message['subject'], $html, $tenant['name'] ?? null, $tenant['email'] ?? null);

        return $result['sent'] ? ['status' => 'sent', 'error' => null] : ['status' => 'failed', 'error' => $result['error']];
    }
}
