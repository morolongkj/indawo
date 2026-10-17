<?php

namespace App\Platform\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Modules\ModuleRegistry;
use App\Models\PlanFeatureModel;
use App\Models\PlanModuleModel;
use App\Models\SubscriptionPlanModel;
use App\Models\TenantSubscriptionModel;

/**
 * Subscription plan management for super admins. Plans, their modules and
 * feature flags are pure data — no code changes are needed to add a plan.
 */
final class PlanService
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly AuditService $audit,
    ) {
    }

    public function all(): array
    {
        $plans = (new SubscriptionPlanModel())->orderBy('sort_order')->orderBy('name')->findAll();

        return array_map(fn ($p) => $this->present($p), $plans);
    }

    public function find(string $id): array
    {
        $plan = (new SubscriptionPlanModel())->find($id) ?? throw new NotFoundException('Plan not found.');

        return $this->present($plan);
    }

    public function create(array $data): array
    {
        $plans = new SubscriptionPlanModel();
        if ($plans->withDeleted()->where('code', $data['code'])->countAllResults() > 0) {
            throw new ConflictException('A plan with this code already exists.', ['code' => 'Code is already in use.']);
        }

        $id = (new SubscriptionPlanModel())->create($this->planColumns($data));
        $this->syncModules($id, $data['modules'] ?? []);
        $this->syncFeatures($id, $data['features'] ?? []);

        $plan = $this->find($id);
        $this->audit->log('plan.created', 'subscription_plan', $id, null, $plan, tenantId: null);

        return $plan;
    }

    public function update(string $id, array $data): array
    {
        $before = $this->find($id);

        $columns = $this->planColumns($data);
        unset($columns['code']);
        if ($columns !== []) {
            (new SubscriptionPlanModel())->update($id, $columns);
        }
        if (array_key_exists('modules', $data)) {
            $this->syncModules($id, $data['modules']);
        }
        if (array_key_exists('features', $data)) {
            $this->syncFeatures($id, $data['features']);
        }

        $after = $this->find($id);
        $this->audit->log('plan.updated', 'subscription_plan', $id, $before, $after, tenantId: null);

        // Plan module changes take effect for subscribed tenants immediately
        // (ModuleService checks entitlement on every request). Modules removed
        // from the plan stop working; data is retained.
        return $after;
    }

    /**
     * Plans in use are deactivated (hidden from signup), never removed.
     */
    public function delete(string $id): void
    {
        $plan  = $this->find($id);
        $inUse = db_connect()->table('tenant_subscriptions')->where('plan_id', $id)
            ->whereIn('status', TenantSubscriptionModel::CURRENT_STATUSES)->countAllResults();

        if ($inUse > 0) {
            (new SubscriptionPlanModel())->update($id, ['is_active' => 0, 'is_public' => 0]);
            $this->audit->log('plan.deactivated', 'subscription_plan', $id, ['is_active' => true], ['is_active' => false], tenantId: null);

            throw new ConflictException("This plan is used by {$inUse} organisation(s). It has been deactivated instead of deleted.", [], 'PLAN_IN_USE');
        }

        (new SubscriptionPlanModel())->delete($id);
        $this->audit->log('plan.deleted', 'subscription_plan', $id, ['code' => $plan['code']], null, tenantId: null);
    }

    private function planColumns(array $data): array
    {
        $columns = array_intersect_key($data, array_flip([
            'code', 'name', 'description', 'price_monthly', 'price_yearly', 'currency', 'trial_days',
            'max_users', 'max_branches', 'max_storage_mb', 'max_monthly_transactions', 'is_public', 'is_active', 'sort_order',
        ]));
        foreach (['is_public', 'is_active'] as $flag) {
            if (array_key_exists($flag, $columns)) {
                $columns[$flag] = filter_var($columns[$flag], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
        }
        foreach (['max_users', 'max_branches', 'max_storage_mb', 'max_monthly_transactions'] as $limit) {
            if (array_key_exists($limit, $columns) && ($columns[$limit] === '' || $columns[$limit] === null)) {
                $columns[$limit] = null; // unlimited
            }
        }

        return $columns;
    }

    private function syncModules(string $planId, array $moduleKeys): void
    {
        $moduleKeys = array_values(array_unique($moduleKeys));
        foreach ($moduleKeys as $key) {
            if (! $this->registry->has($key)) {
                throw new ValidationException("Unknown module '{$key}'.", ['modules' => "Unknown module '{$key}'."]);
            }
            // A plan must include the dependencies of every module it offers.
            foreach ($this->registry->dependenciesOf($key) as $dep) {
                if (! $this->registry->get($dep)->isCore() && ! in_array($dep, $moduleKeys, true)) {
                    throw new ValidationException(
                        "{$this->registry->get($key)->name()} requires {$this->registry->get($dep)->name()} in the same plan.",
                        ['modules' => "Missing dependency '{$dep}' for '{$key}'."],
                    );
                }
            }
        }

        (new PlanModuleModel())->where('plan_id', $planId)->delete();
        foreach ($moduleKeys as $key) {
            if (! $this->registry->get($key)->isCore()) {
                (new PlanModuleModel())->insert(['plan_id' => $planId, 'module_key' => $key]);
            }
        }
    }

    /** @param array<string, bool>|list<string> $features */
    private function syncFeatures(string $planId, array $features): void
    {
        // Accept either ["api_access", ...] or {"api_access": true, ...}
        $map = array_is_list($features) ? array_fill_keys($features, true) : $features;
        $known = [];
        foreach ($this->registry->all() as $module) {
            $known += $module->features();
        }

        (new PlanFeatureModel())->where('plan_id', $planId)->delete();
        foreach ($map as $key => $enabled) {
            if (! isset($known[$key])) {
                throw new ValidationException("Unknown feature '{$key}'.", ['features' => "Unknown feature '{$key}'."]);
            }
            (new PlanFeatureModel())->insert(['plan_id' => $planId, 'feature_key' => $key, 'enabled' => filter_var($enabled, FILTER_VALIDATE_BOOLEAN) ? 1 : 0]);
        }
    }

    private function present(array $plan): array
    {
        $modules  = array_column((new PlanModuleModel())->where('plan_id', $plan['id'])->findAll(), 'module_key');
        $features = (new PlanFeatureModel())->where('plan_id', $plan['id'])->findAll();
        $tenants  = db_connect()->table('tenant_subscriptions')->where('plan_id', $plan['id'])
            ->whereIn('status', TenantSubscriptionModel::CURRENT_STATUSES)->countAllResults();

        foreach (['max_users', 'max_branches', 'max_storage_mb', 'max_monthly_transactions', 'trial_days', 'sort_order'] as $int) {
            $plan[$int] = $plan[$int] === null ? null : (int) $plan[$int];
        }

        return [
            ...$plan,
            'price_monthly' => (float) $plan['price_monthly'],
            'price_yearly'  => (float) $plan['price_yearly'],
            'is_public'     => (bool) (int) $plan['is_public'],
            'is_active'     => (bool) (int) $plan['is_active'],
            'modules'       => $modules,
            'features'      => array_map(static fn ($v) => (bool) (int) $v, array_column($features, 'enabled', 'feature_key')),
            'tenants_count' => $tenants,
        ];
    }
}
