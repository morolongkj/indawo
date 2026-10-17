<?php

namespace App\Platform\Controllers;

use App\Models\TenantModel;
use CodeIgniter\HTTP\ResponseInterface;

final class DashboardController extends PlatformController
{
    public function index(): ResponseInterface
    {
        $db       = db_connect();
        $byStatus = array_column(
            $db->table('tenants')->select('status, COUNT(*) AS c')->where('deleted_at', null)->groupBy('status')->get()->getResultArray(),
            'c',
            'status',
        );
        $statuses = array_fill_keys(TenantModel::STATUSES, 0);
        foreach ($byStatus as $status => $count) {
            $statuses[$status] = (int) $count;
        }

        $byPlan = $db->table('tenant_subscriptions ts')
            ->select('sp.name, sp.code, COUNT(*) AS tenants')
            ->join('subscription_plans sp', 'sp.id = ts.plan_id')
            ->whereIn('ts.status', ['trialing', 'active', 'past_due'])
            ->groupBy(['sp.name', 'sp.code'])->get()->getResultArray();

        $trialsEnding = (new TenantModel())->where('status', 'trial')
            ->where('trial_ends_at <=', date('Y-m-d H:i:s', strtotime('+7 days')))
            ->orderBy('trial_ends_at')->findAll(10);

        $commissions = \App\Modules\Marketplace\Services\CommissionService::platformSummary();
        $now = date('Y-m-d H:i:s');
        $active = static fn (string $table, string $start, string $end) => $db->table($table)->where('status', 'active')
            ->groupStart()->where($start, null)->orWhere($start . ' <=', $now)->groupEnd()
            ->groupStart()->where($end, null)->orWhere($end . ' >=', $now)->groupEnd()->countAllResults();

        return $this->ok([
            'mrr_estimate'   => \App\Platform\Services\SubscriptionBillingService::mrr(),
            'marketplace_bookings' => $db->table('bookings')->where('source', 'marketplace')->where('deleted_at', null)->whereNotIn('status', ['draft', 'cancelled'])->countAllResults(),
            'marketplace_bookings_30d' => $db->table('bookings')->where('source', 'marketplace')->where('deleted_at', null)->whereNotIn('status', ['draft', 'cancelled'])->where('created_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))->countAllResults(),
            'commission_earned' => array_values(array_filter($commissions, static fn ($c) => in_array($c['status'], ['earned', 'settled'], true))),
            'commission_pending' => array_values(array_filter($commissions, static fn ($c) => $c['status'] === 'pending')),
            'active_adverts' => $active('adverts', 'start_at', 'end_at'),
            'active_promotions' => $active('marketplace_promotions', 'starts_at', 'ends_at'),
            'tenants_total'  => array_sum($statuses),
            'tenants_by_status' => $statuses,
            'users_total'    => $db->table('users')->where('deleted_at', null)->countAllResults(),
            'tenants_by_plan'=> array_map(static fn ($r) => [...$r, 'tenants' => (int) $r['tenants']], $byPlan),
            'trials_ending'  => array_map(static fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'slug' => $t['slug'], 'trial_ends_at' => $t['trial_ends_at']], $trialsEnding),
            'recent_tenants' => array_map(
                static fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'status' => $t['status'], 'created_at' => $t['created_at']],
                (new TenantModel())->orderBy('created_at', 'desc')->findAll(5),
            ),
        ]);
    }
}
