<?php

namespace App\Commands;

use App\Models\TenantModel;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Finance\Services\FinanceIntegration;
use App\Modules\Notifications\Services\ReminderService;
use App\Modules\Ticketing\Services\TicketOrderService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Cron (every 15 minutes): periodic housekeeping for every operational
 * organisation, each run inside that tenant's own context.
 *
 *  - invoices past due → overdue; sent quotations past validity → expired
 *  - lapsed tentative booking holds → cancelled (inventory released)
 *  - unpaid ticket reservations → expired
 *  - check-in / check-out / event reminders
 *  - platform: start/stop scheduled adverts and promotions
 */
final class RunScheduledJobs extends BaseCommand
{
    protected $group = 'Indawo';
    protected $name = 'indawo:jobs';
    protected $description = 'Run scheduled jobs: overdue invoices, expiries, released holds, reminders, adverts/promotions.';

    public function run(array $params): void
    {
        $context = service('tenantContext');
        $modules = service('moduleService');
        foreach ((new TenantModel())->whereIn('status', TenantModel::OPERATIONAL_STATUSES)->findAll() as $tenant) {
            try {
                $summary = $context->runAs($tenant, static function () use ($tenant, $modules): array {
                    $out = [];
                    if ($modules->isEnabled('finance', $tenant['id'])) {
                        $out['overdue_invoices'] = FinanceIntegration::invoices()->markOverdue();
                        $out['expired_quotations'] = FinanceIntegration::quotations()->expireDue();
                    }
                    if ($modules->isEnabled('bookings', $tenant['id'])) {
                        $out['released_holds'] = self::releaseHolds();
                    }
                    if ($modules->isEnabled('ticketing', $tenant['id'])) {
                        $out['expired_ticket_orders'] = TicketOrderService::make()->expireDue();
                    }
                    $out['reminders'] = ReminderService::run();

                    return array_filter($out);
                });
                if ($summary !== []) {
                    CLI::write($tenant['name'] . ': ' . json_encode($summary));
                }
            } catch (\Throwable $e) {
                log_message('error', 'Scheduled jobs failed for tenant {id}: {message}', ['id' => $tenant['id'], 'message' => $e->getMessage()]);
                CLI::error("{$tenant['name']}: {$e->getMessage()}");
            }
        }
        $this->platform();
        CLI::write('Scheduled jobs complete.', 'green');
    }

    /** Cancels unconfirmed bookings whose tentative hold has lapsed (no money taken). */
    private static function releaseHolds(): int
    {
        $count = 0;
        $bookings = FinanceIntegration::bookings();
        foreach ((new BookingModel())->whereIn('status', ['pending', 'quotation_sent', 'awaiting_payment'])->where('hold_expires_at <', date('Y-m-d H:i:s'))->findAll() as $booking) {
            $paid = db_connect()->table('invoices')->where('tenant_id', $booking['tenant_id'])->where('booking_id', $booking['id'])->where('amount_paid >', 0)->countAllResults();
            if ($paid > 0) {
                continue; // money received: staff decide
            }
            $bookings->cancel($booking['id'], 'Tentative hold expired');
            $count++;
        }

        return $count;
    }

    private function platform(): void
    {
        $db = db_connect();
        $now = date('Y-m-d H:i:s');
        foreach (['adverts' => ['start_at', 'end_at'], 'marketplace_promotions' => ['starts_at', 'ends_at']] as $table => [$start, $end]) {
            $db->table($table)->where('status', 'scheduled')->where("{$start} <=", $now)->update(['status' => 'active', 'updated_at' => $now]);
            $expired = $db->table($table)->whereIn('status', ['active', 'scheduled'])->where("{$end} <", $now)->update(['status' => 'expired', 'updated_at' => $now]);
            if ($db->affectedRows() > 0) {
                CLI::write("Expired {$db->affectedRows()} {$table}.");
            }
        }
    }
}
