<?php

namespace App\Core\Subscriptions;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\LimitExceededException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Modules\ModuleRegistry;
use App\Core\Tenancy\TenantContext;
use App\Models\PlanFeatureModel;
use App\Models\PlanModuleModel;
use App\Models\SubscriptionPlanModel;
use App\Models\TenantModel;
use App\Models\TenantSubscriptionModel;

/**
 * Plans, entitlements and limits. Plans live entirely in the database
 * (subscription_plans + subscription_plan_modules/features); nothing here is
 * hard-coded per plan.
 */
final class SubscriptionService
{
    /**
     * Limit key => plan column. Usage for each limit is supplied by the module
     * that owns the counted entity (ModuleDefinition::usageCounters()).
     */
    public const LIMITS = [
        'users'                => 'max_users',
        'branches'             => 'max_branches',
        'storage_mb'           => 'max_storage_mb',
        'monthly_transactions' => 'max_monthly_transactions',
    ];

    /** @var array<string, array|null> */
    private array $currentCache = [];

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function current(string $tenantId): ?array
    {
        if (! array_key_exists($tenantId, $this->currentCache)) {
            $sub = (new TenantSubscriptionModel())->forTenant($tenantId)->current();
            if ($sub !== null) {
                $sub['plan'] = (new SubscriptionPlanModel())->withDeleted()->find($sub['plan_id']);
            }
            $this->currentCache[$tenantId] = $sub;
        }

        return $this->currentCache[$tenantId];
    }

    /** @return list<string> */
    public function entitledModuleKeys(string $tenantId): array
    {
        $sub = $this->current($tenantId);
        if ($sub === null) {
            return [];
        }

        return $this->planModuleKeys($sub['plan_id']);
    }

    /** @return list<string> */
    public function planModuleKeys(string $planId): array
    {
        return array_column((new PlanModuleModel())->where('plan_id', $planId)->findAll(), 'module_key');
    }

    /** @return array<string, bool> */
    public function planFeatureFlags(string $planId): array
    {
        $rows = (new PlanFeatureModel())->where('plan_id', $planId)->findAll();

        return array_map(static fn ($v) => (bool) (int) $v, array_column($rows, 'enabled', 'feature_key'));
    }

    /**
     * Effective limits: plan values with per-tenant overrides applied.
     * null means unlimited.
     *
     * @return array<string, int|null>
     */
    public function limits(string $tenantId): array
    {
        $sub       = $this->current($tenantId);
        $plan      = $sub['plan'] ?? null;
        $overrides = $sub['limit_overrides'] ?? [];

        $limits = [];
        foreach (self::LIMITS as $key => $column) {
            // No plan => nothing allowed. A NULL plan column means unlimited.
            $value = match (true) {
                array_key_exists($key, $overrides) => $overrides[$key],
                $plan === null                     => 0,
                default                            => $plan[$column],
            };
            $limits[$key] = $value === null || $value === '' ? null : (int) $value;
        }

        return $limits;
    }

    /** @return array<string, int> */
    public function usage(string $tenantId): array
    {
        $usage = [];
        foreach ($this->registry->all() as $module) {
            foreach ($module->usageCounters() as $key => $counter) {
                $usage[$key] = (int) $this->context->runAs(['id' => $tenantId], $counter);
            }
        }

        return $usage;
    }

    /**
     * Throws when adding $increment more of $limitKey would exceed the plan.
     */
    public function assertWithinLimit(string $tenantId, string $limitKey, int $increment = 1): void
    {
        $limit = $this->limits($tenantId)[$limitKey] ?? null;
        if ($limit === null) {
            return;
        }

        $used = $this->usage($tenantId)[$limitKey] ?? 0;
        if ($used + $increment > $limit) {
            throw new LimitExceededException(
                "Your plan allows {$limit} " . str_replace('_', ' ', $limitKey) . '. Upgrade your subscription to add more.',
                ['limit' => $limitKey, 'allowed' => $limit, 'used' => $used],
            );
        }
    }

    public function summary(string $tenantId): array
    {
        $sub    = $this->current($tenantId);
        $tenant = (new TenantModel())->find($tenantId);

        return [
            'tenant_status' => $tenant['status'] ?? null,
            'trial_ends_at' => $tenant['trial_ends_at'] ?? null,
            'subscription'  => $sub,
            'limits'        => $this->limits($tenantId),
            'usage'         => $this->usage($tenantId),
        ];
    }

    /**
     * Start or change a tenant's plan. Ends the previous subscription and
     * returns the new one. Callers must reconcile modules afterwards
     * (ModuleService::reconcileWithPlan) — see TenantProvisioningService.
     */
    public function subscribe(string $tenantId, string $planId, array $options = []): array
    {
        $plan = (new SubscriptionPlanModel())->find($planId)
            ?? throw new NotFoundException('Subscription plan not found.');

        $model    = (new TenantSubscriptionModel())->forTenant($tenantId);
        $previous = $model->current();
        $now      = date('Y-m-d H:i:s');

        if ($previous !== null) {
            $model->update($previous['id'], ['status' => 'cancelled', 'ends_at' => $now, 'cancelled_at' => $now]);
        }

        $trialDays  = (int) ($options['trial_days'] ?? 0);
        $isTrial    = $trialDays > 0;
        $trialEnds  = $isTrial ? date('Y-m-d H:i:s', strtotime("+{$trialDays} days")) : null;
        $cycle      = $options['billing_cycle'] ?? 'monthly';

        $id = $model->create([
            'plan_id'            => $planId,
            'status'             => $isTrial ? 'trialing' : 'active',
            'billing_cycle'      => $cycle,
            'starts_at'          => $now,
            'trial_ends_at'      => $trialEnds,
            'current_period_end' => $options['current_period_end'] ?? ($isTrial ? $trialEnds : date('Y-m-d H:i:s', strtotime($cycle === 'yearly' ? '+1 year' : '+1 month'))),
            'limit_overrides'    => $options['limit_overrides'] ?? ($previous['limit_overrides'] ?? []),
            'notes'              => $options['notes'] ?? null,
        ]);

        $tenantUpdate = $isTrial ? ['status' => 'trial', 'trial_ends_at' => $trialEnds] : [];
        if (! $isTrial && in_array((new TenantModel())->find($tenantId)['status'] ?? '', ['trial', 'past_due'], true)) {
            $tenantUpdate['status'] = 'active';
        }
        if ($tenantUpdate !== []) {
            (new TenantModel())->update($tenantId, $tenantUpdate);
        }

        $this->forget($tenantId);
        $this->audit->log(
            'subscription.changed',
            'tenant_subscription',
            $id,
            $previous ? ['plan_id' => $previous['plan_id'], 'status' => $previous['status']] : null,
            ['plan_id' => $planId, 'plan_code' => $plan['code'], 'status' => $isTrial ? 'trialing' : 'active'],
            tenantId: $tenantId,
        );

        return $this->current($tenantId);
    }

    public function updateLimitOverrides(string $tenantId, array $overrides): array
    {
        $sub = $this->current($tenantId) ?? throw new NotFoundException('Tenant has no active subscription.');
        $clean = array_intersect_key($overrides, self::LIMITS);
        (new TenantSubscriptionModel())->forTenant($tenantId)->update($sub['id'], ['limit_overrides' => $clean]);
        $this->audit->log('subscription.limits_changed', 'tenant_subscription', $sub['id'], $sub['limit_overrides'] ?? [], $clean, tenantId: $tenantId);
        $this->forget($tenantId);

        return $this->limits($tenantId);
    }

    public function forget(?string $tenantId = null): void
    {
        if ($tenantId === null) {
            $this->currentCache = [];
        } else {
            unset($this->currentCache[$tenantId]);
        }
    }
}
