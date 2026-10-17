<?php

namespace App\Core\Modules;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ModuleDisabledException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Models\ModuleModel;
use App\Models\TenantModuleModel;

/**
 * The single authority on whether a module is usable by a tenant.
 *
 * A module is enabled for a tenant when ALL of the following hold:
 *  1. it exists in the registry and is not planned / globally disabled
 *  2. it is core, OR (it is included in the tenant's current plan AND the
 *     tenant has switched it on in tenant_modules)
 *  3. all of its dependencies are enabled (checked recursively)
 */
final class ModuleService
{
    /** @var array<string, list<string>> tenantId => enabled keys (request cache) */
    private array $cache = [];

    private ?array $globalStatuses = null;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly SubscriptionService $subscriptions,
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function registry(): ModuleRegistry
    {
        return $this->registry;
    }

    public function isEnabled(string $moduleKey, ?string $tenantId = null): bool
    {
        $tenantId ??= $this->context->tenantId();

        return $tenantId !== null && in_array($moduleKey, $this->enabledKeys($tenantId), true);
    }

    public function requireEnabled(?string $tenantId, string $moduleKey): void
    {
        if (! $this->isEnabled($moduleKey, $tenantId)) {
            $name = $this->registry->has($moduleKey) ? $this->registry->get($moduleKey)->name() : $moduleKey;

            throw new ModuleDisabledException("The {$name} module is not enabled for this organisation.", [
                'module' => $moduleKey,
            ]);
        }
    }

    /** @return list<string> */
    public function enabledKeys(string $tenantId): array
    {
        if (isset($this->cache[$tenantId])) {
            return $this->cache[$tenantId];
        }

        $entitled = [...$this->subscriptions->entitledModuleKeys($tenantId), ...$this->overrideKeys($tenantId)];
        $switched = $this->switchedOnKeys($tenantId);

        $candidates = [];
        foreach ($this->registry->all() as $key => $module) {
            if (! $this->isGloballyAvailable($key)) {
                continue;
            }
            if ($module->isCore() || (in_array($key, $entitled, true) && in_array($key, $switched, true))) {
                $candidates[$key] = true;
            }
        }

        // Drop any module whose dependency chain is not fully enabled.
        $enabled = array_values(array_filter(
            array_keys($candidates),
            fn (string $key): bool => array_reduce(
                $this->registry->dependenciesOf($key),
                static fn (bool $ok, string $dep) => $ok && isset($candidates[$dep]),
                true,
            ),
        ));

        return $this->cache[$tenantId] = $enabled;
    }

    /**
     * Full catalog from the tenant's point of view (used by the Modules
     * settings page and the super-admin tenant view).
     */
    public function catalogFor(string $tenantId): array
    {
        $entitled = $this->subscriptions->entitledModuleKeys($tenantId);
        $enabled  = $this->enabledKeys($tenantId);
        $rows     = $this->tenantModuleRows($tenantId);
        $override = $this->overrideKeys($tenantId);

        $out = [];
        foreach ($this->registry->all() as $key => $module) {
            $out[] = [
                ...$module->toArray(),
                'availability'  => $this->globalStatus($key),
                'entitled'      => $module->isCore() || in_array($key, $entitled, true) || in_array($key, $override, true),
                'plan_override' => in_array($key, $override, true),
                'enabled'       => in_array($key, $enabled, true),
                'dependents'    => $this->registry->dependentsOf($key),
                'configuration' => array_replace($module->defaultConfiguration(), $rows[$key]['configuration'] ?? []),
                'enabled_at'    => $rows[$key]['enabled_at'] ?? null,
            ];
        }
        usort($out, static fn ($a, $b) => $a['sort_order'] <=> $b['sort_order']);

        return $out;
    }

    /**
     * Enable a module for a tenant.
     *
     * @param bool $withDependencies also enable missing (entitled) dependencies
     * @param bool $ignoreEntitlement platform admin override (outside plan)
     *
     * @return list<string> keys that were enabled
     */
    public function enable(string $tenantId, string $moduleKey, bool $withDependencies = false, bool $ignoreEntitlement = false): array
    {
        $module = $this->definition($moduleKey);
        if ($module->isCore()) {
            return [];
        }

        $toEnable = [...$this->registry->dependenciesOf($moduleKey), $moduleKey];
        $enabled  = $this->enabledKeys($tenantId);
        $entitled = [...$this->subscriptions->entitledModuleKeys($tenantId), ...$this->overrideKeys($tenantId)];

        $missingDeps = array_values(array_filter(
            $this->registry->dependenciesOf($moduleKey),
            fn (string $dep) => ! in_array($dep, $enabled, true),
        ));

        if ($missingDeps !== [] && ! $withDependencies) {
            throw new ConflictException(
                "{$module->name()} requires: " . $this->names($missingDeps) . '.',
                ['missing_dependencies' => $missingDeps],
                'MODULE_DEPENDENCIES_MISSING',
            );
        }

        foreach ($toEnable as $key) {
            if (in_array($key, $enabled, true)) {
                continue;
            }
            if (! $this->isGloballyAvailable($key)) {
                throw new ConflictException("{$this->registry->get($key)->name()} is not currently available.", [], 'MODULE_UNAVAILABLE');
            }
            if (! $ignoreEntitlement && ! $this->registry->get($key)->isCore() && ! in_array($key, $entitled, true)) {
                throw new ConflictException(
                    "{$this->registry->get($key)->name()} is not included in your subscription plan.",
                    ['module' => $key],
                    'MODULE_NOT_IN_PLAN',
                );
            }
        }

        $changed = [];
        foreach ($toEnable as $key) {
            if (in_array($key, $enabled, true) || $this->registry->get($key)->isCore()) {
                continue;
            }
            $outsidePlan = $ignoreEntitlement && ! in_array($key, $entitled, true);
            $this->writeState($tenantId, $key, true, $outsidePlan ? true : null);
            $changed[] = $key;
            $this->audit->log('module.enabled', 'module', $key, null, ['enabled' => true, 'plan_override' => $outsidePlan], tenantId: $tenantId);
        }

        $this->forget($tenantId);

        return $changed;
    }

    /**
     * Disable a module. Blocked while dependent modules are still enabled,
     * unless $cascade is true (then dependents are disabled too).
     *
     * @return list<string> keys that were disabled
     */
    public function disable(string $tenantId, string $moduleKey, bool $cascade = false): array
    {
        $module = $this->definition($moduleKey);
        if ($module->isCore()) {
            throw new ConflictException("{$module->name()} is a core module and cannot be disabled.", [], 'MODULE_IS_CORE');
        }

        $enabled           = $this->enabledKeys($tenantId);
        $activeDependents  = array_values(array_filter(
            $this->registry->dependentsOf($moduleKey),
            static fn (string $k) => in_array($k, $enabled, true),
        ));

        if ($activeDependents !== [] && ! $cascade) {
            throw new ConflictException(
                "Disable these modules first: " . $this->names($activeDependents) . '.',
                ['active_dependents' => $activeDependents],
                'MODULE_HAS_DEPENDENTS',
            );
        }

        $changed = [];
        foreach ([...array_reverse($activeDependents), $moduleKey] as $key) {
            $this->writeState($tenantId, $key, false, false);
            $changed[] = $key;
            $this->audit->log('module.disabled', 'module', $key, ['enabled' => true], ['enabled' => false], tenantId: $tenantId);
        }

        $this->forget($tenantId);

        return $changed;
    }

    public function configuration(string $tenantId, string $moduleKey): array
    {
        $module = $this->definition($moduleKey);
        $row    = $this->tenantModuleRows($tenantId)[$moduleKey] ?? null;

        return array_replace($module->defaultConfiguration(), $row['configuration'] ?? []);
    }

    public function updateConfiguration(string $tenantId, string $moduleKey, array $configuration): array
    {
        $this->requireEnabled($tenantId, $moduleKey);
        $module  = $this->definition($moduleKey);
        $allowed = array_keys($module->defaultConfiguration());
        $old     = $this->configuration($tenantId, $moduleKey);
        $new     = array_replace($old, array_intersect_key($configuration, array_flip($allowed)));

        $model = $this->model($tenantId);
        $row   = $model->where('module_key', $moduleKey)->first();
        if ($row === null) {
            $model->insert(['module_key' => $moduleKey, 'enabled' => $module->isCore() ? 1 : 0, 'configuration' => $new]);
        } else {
            $model->update($row['id'], ['configuration' => $new]);
        }

        $this->audit->log('module.configured', 'module', $moduleKey, $old, $new, tenantId: $tenantId);

        return $new;
    }

    /**
     * After a plan change: switch off modules the tenant is no longer entitled
     * to (dependents first). Data is kept; re-enabling restores access.
     *
     * @return list<string> modules disabled
     */
    public function reconcileWithPlan(string $tenantId): array
    {
        $this->forget($tenantId);
        $entitled = [...$this->subscriptions->entitledModuleKeys($tenantId), ...$this->overrideKeys($tenantId)];
        $disabled = [];

        foreach ($this->switchedOnKeys($tenantId) as $key) {
            if (! $this->registry->has($key) || $this->registry->get($key)->isCore() || in_array($key, $entitled, true)) {
                continue;
            }
            $this->writeState($tenantId, $key, false);
            $disabled[] = $key;
            $this->audit->log('module.disabled', 'module', $key, ['enabled' => true], ['enabled' => false, 'reason' => 'plan_change'], tenantId: $tenantId);
        }
        $this->forget($tenantId);

        return $disabled;
    }

    /**
     * Enable every available module in the tenant's plan (new tenants).
     */
    public function enableAllEntitled(string $tenantId): void
    {
        foreach ($this->subscriptions->entitledModuleKeys($tenantId) as $key) {
            if ($this->registry->has($key) && $this->isGloballyAvailable($key) && ! $this->registry->get($key)->isCore()) {
                $this->writeState($tenantId, $key, true);
            }
        }
        $this->forget($tenantId);
    }

    public function forget(?string $tenantId = null): void
    {
        if ($tenantId === null) {
            $this->cache          = [];
            $this->globalStatuses = null;
        } else {
            unset($this->cache[$tenantId]);
        }
        $this->subscriptions->forget($tenantId);
    }

    public function globalStatus(string $key): string
    {
        if ($this->globalStatuses === null) {
            $this->globalStatuses = array_column((new ModuleModel())->findAll(), 'status', 'module_key');
        }

        if ($this->registry->get($key)->status() === ModuleDefinition::STATUS_PLANNED) {
            return ModuleModel::STATUS_PLANNED;
        }

        return $this->globalStatuses[$key] ?? ModuleModel::STATUS_ACTIVE;
    }

    private function isGloballyAvailable(string $key): bool
    {
        return $this->registry->has($key) && $this->globalStatus($key) === ModuleModel::STATUS_ACTIVE;
    }

    private function definition(string $key): ModuleDefinition
    {
        if (! $this->registry->has($key)) {
            throw new NotFoundException("Unknown module '{$key}'.");
        }

        return $this->registry->get($key);
    }

    private function model(string $tenantId): TenantModuleModel
    {
        return (new TenantModuleModel())->forTenant($tenantId);
    }

    /** @return array<string, array> keyed by module_key */
    private function tenantModuleRows(string $tenantId): array
    {
        return array_column($this->model($tenantId)->findAll(), null, 'module_key');
    }

    /** @return list<string> */
    private function switchedOnKeys(string $tenantId): array
    {
        return array_keys(array_filter($this->tenantModuleRows($tenantId), static fn ($r) => (int) $r['enabled'] === 1));
    }

    /** @return list<string> modules granted outside the plan by a super admin */
    private function overrideKeys(string $tenantId): array
    {
        return array_keys(array_filter($this->tenantModuleRows($tenantId), static fn ($r) => (int) ($r['plan_override'] ?? 0) === 1));
    }

    /**
     * @param bool|null $planOverride null = leave unchanged
     */
    private function writeState(string $tenantId, string $key, bool $enabled, ?bool $planOverride = null): void
    {
        $model = $this->model($tenantId);
        $row   = $model->where('module_key', $key)->first();
        $now   = date('Y-m-d H:i:s');

        $data = $enabled
            ? ['enabled' => 1, 'enabled_at' => $now, 'disabled_at' => null]
            : ['enabled' => 0, 'disabled_at' => $now];
        if ($planOverride !== null) {
            $data['plan_override'] = $planOverride ? 1 : 0;
        }

        if ($row === null) {
            $model->insert(['module_key' => $key, ...$data, 'configuration' => $this->registry->get($key)->defaultConfiguration()]);
            if ($enabled) {
                // First activation for this tenant: let the module seed its defaults.
                $this->context->runAs(['id' => $tenantId], fn () => $this->registry->get($key)->onInstall($tenantId));
            }
        } else {
            $model->update($row['id'], $data);
        }
    }

    /**
     * Implementations contributed to an extension point by the modules that
     * are enabled for the tenant (e.g. 'resources.occupancy' providers).
     *
     * @return list<object>
     */
    public function extensions(string $point, ?string $tenantId = null): array
    {
        $tenantId ??= $this->context->tenantId();
        $out      = [];
        foreach ($this->registry->all() as $key => $module) {
            if ($tenantId === null || ! $this->isEnabled($key, $tenantId)) {
                continue;
            }
            foreach ($module->extensions()[$point] ?? [] as $class) {
                $out[] = is_string($class) ? new $class() : $class;
            }
        }

        return $out;
    }

    private function names(array $keys): string
    {
        return implode(', ', array_map(fn ($k) => $this->registry->get($k)->name(), $keys));
    }
}
