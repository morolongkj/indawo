<?php

namespace App\Commands;

use App\Modules\Notifications\Services\NotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Cron (every minute): deliver queued email/SMS notifications with retries. */
final class SendNotifications extends BaseCommand
{
    protected $group = 'Indawo';
    protected $name = 'indawo:notifications';
    protected $description = 'Deliver queued notifications (email, SMS, ...) with retry.';

    public function run(array $params): void
    {
        $counts = NotificationService::flushQueue((int) ($params[0] ?? 200));
        CLI::write(sprintf('Sent %d, failed %d, skipped %d.', $counts['sent'], $counts['failed'], $counts['skipped']));
    }
}
