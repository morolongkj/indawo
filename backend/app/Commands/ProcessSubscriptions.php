<?php

namespace App\Commands;

use App\Models\PlatformSettingModel;
use App\Models\TenantModel;
use App\Models\TenantSubscriptionModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Daily subscription housekeeping (cron, e.g. Hostinger "Cron Jobs"):
 *   - trials past their end date            -> tenant past_due
 *   - past_due beyond the grace period      -> tenant suspended
 *
 *   0 1 * * * php /path/to/backend/spark indawo:subscriptions
 */
class ProcessSubscriptions extends BaseCommand
{
    protected $group       = 'Indawo';
    protected $name        = 'indawo:subscriptions';
    protected $description = 'Expire trials and suspend organisations past their grace period.';

    public function run(array $params)
    {
        $now     = date('Y-m-d H:i:s');
        $grace   = (int) (new PlatformSettingModel())->get('past_due_grace_days');
        $tenants = new TenantModel();
        $audit   = service('audit');

        foreach ((new TenantModel())->where('status', 'trial')->where('trial_ends_at <', $now)->findAll() as $tenant) {
            $tenants->update($tenant['id'], ['status' => 'past_due']);
            $sub = (new TenantSubscriptionModel())->forTenant($tenant['id'])->current();
            if ($sub !== null && $sub['status'] === 'trialing') {
                (new TenantSubscriptionModel())->forTenant($tenant['id'])->update($sub['id'], ['status' => 'past_due']);
            }
            $audit->log('tenant.trial_expired', 'tenant', $tenant['id'], ['status' => 'trial'], ['status' => 'past_due'], tenantId: $tenant['id'], actorType: 'system');
            CLI::write("Trial expired: {$tenant['name']}");
        }

        // Paid periods that ran out without a renewal payment become past due.
        foreach ((new TenantModel())->where('status', 'active')->findAll() as $tenant) {
            $sub = (new TenantSubscriptionModel())->forTenant($tenant['id'])->current();
            if ($sub !== null && $sub['status'] === 'active' && $sub['current_period_end'] !== null && $sub['current_period_end'] < $now) {
                (new TenantSubscriptionModel())->forTenant($tenant['id'])->update($sub['id'], ['status' => 'past_due']);
                $tenants->update($tenant['id'], ['status' => 'past_due']);
                $audit->log('subscription.renewal_due', 'tenant', $tenant['id'], ['status' => 'active'], ['status' => 'past_due'], tenantId: $tenant['id'], actorType: 'system');
                CLI::write("Renewal overdue: {$tenant['name']}", 'yellow');
            }
        }

        $cutoff = date('Y-m-d H:i:s', strtotime("-{$grace} days"));
        foreach ((new TenantModel())->where('status', 'past_due')->where('status_changed_at <', $cutoff)->findAll() as $tenant) {
            $tenants->update($tenant['id'], ['status' => 'suspended', 'suspended_at' => $now]);
            $audit->log('tenant.suspended', 'tenant', $tenant['id'], ['status' => 'past_due'], ['status' => 'suspended'], ['reason' => 'grace_period_elapsed'], tenantId: $tenant['id'], actorType: 'system');
            CLI::write("Suspended: {$tenant['name']}", 'yellow');
        }

        CLI::write('Subscription processing complete.', 'green');
    }
}
