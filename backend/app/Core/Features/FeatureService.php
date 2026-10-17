<?php

namespace App\Core\Features;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Modules\ModuleService;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Models\TenantFeatureModel;

/**
 * Feature flags: small switches inside modules (e.g. public_booking,
 * early_checkin). Distinct from modules. Resolution order:
 *
 *   owning module disabled  -> off
 *   tenant override         -> that value
 *   plan setting            -> that value
 *   catalog default         -> that value
 */
final class FeatureService
{
    /** @var array<string, array<string, bool>> */
    private array $cache = [];

    public function __construct(
        private readonly ModuleService $modules,
        private readonly SubscriptionService $subscriptions,
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function isEnabled(string $featureKey, ?string $tenantId = null): bool
    {
        $tenantId ??= $this->context->tenantId();

        return $tenantId !== null && ($this->resolved($tenantId)[$featureKey] ?? false);
    }

    /**
     * @return list<array{feature_key:string, module_key:string, name:string, description:string, enabled:bool, overridden:bool, plan_default:bool|null}>
     */
    public function listFor(string $tenantId): array
    {
        $resolved  = $this->resolved($tenantId);
        $overrides = $this->overrides($tenantId);
        $planFlags = $this->planFlags($tenantId);
        $out       = [];

        foreach ($this->modules->registry()->all() as $moduleKey => $module) {
            if (! $this->modules->isEnabled($moduleKey, $tenantId)) {
                continue;
            }
            foreach ($module->features() as $key => $feature) {
                $out[] = [
                    'feature_key'  => $key,
                    'module_key'   => $moduleKey,
                    'name'         => $feature['name'],
                    'description'  => $feature['description'] ?? '',
                    'enabled'      => $resolved[$key] ?? false,
                    'overridden'   => array_key_exists($key, $overrides),
                    'plan_default' => $planFlags[$key] ?? null,
                ];
            }
        }

        return $out;
    }

    /** @return array<string, bool> enabled flags only, for the frontend */
    public function enabledMap(string $tenantId): array
    {
        return array_filter($this->resolved($tenantId));
    }

    public function set(string $tenantId, string $featureKey, bool $enabled): void
    {
        $moduleKey = $this->owningModule($featureKey);
        if (! $this->modules->isEnabled($moduleKey, $tenantId)) {
            throw new ConflictException('Enable the owning module before changing this feature.', ['module' => $moduleKey], 'MODULE_DISABLED');
        }

        $model = (new TenantFeatureModel())->forTenant($tenantId);
        $row   = $model->where('feature_key', $featureKey)->first();
        $old   = $this->isEnabled($featureKey, $tenantId);

        if ($row === null) {
            $model->insert(['feature_key' => $featureKey, 'enabled' => $enabled ? 1 : 0]);
        } else {
            $model->update($row['id'], ['enabled' => $enabled ? 1 : 0]);
        }

        unset($this->cache[$tenantId]);
        $this->audit->log('feature.changed', 'feature', $featureKey, ['enabled' => $old], ['enabled' => $enabled], tenantId: $tenantId);
    }

    public function forget(?string $tenantId = null): void
    {
        if ($tenantId === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$tenantId]);
        }
    }

    /** @return array<string, bool> */
    private function resolved(string $tenantId): array
    {
        if (isset($this->cache[$tenantId])) {
            return $this->cache[$tenantId];
        }

        $overrides = $this->overrides($tenantId);
        $planFlags = $this->planFlags($tenantId);
        $flags     = [];

        foreach ($this->modules->registry()->all() as $moduleKey => $module) {
            $moduleOn = $this->modules->isEnabled($moduleKey, $tenantId);
            foreach ($module->features() as $key => $feature) {
                $flags[$key] = $moduleOn && ($overrides[$key] ?? $planFlags[$key] ?? (bool) ($feature['default'] ?? false));
            }
        }

        return $this->cache[$tenantId] = $flags;
    }

    /** @return array<string, bool> */
    private function overrides(string $tenantId): array
    {
        $rows = (new TenantFeatureModel())->forTenant($tenantId)->findAll();

        return array_map(static fn ($v) => (bool) (int) $v, array_column($rows, 'enabled', 'feature_key'));
    }

    /** @return array<string, bool> */
    private function planFlags(string $tenantId): array
    {
        $sub = $this->subscriptions->current($tenantId);

        return $sub === null ? [] : $this->subscriptions->planFeatureFlags($sub['plan_id']);
    }

    private function owningModule(string $featureKey): string
    {
        foreach ($this->modules->registry()->all() as $moduleKey => $module) {
            if (array_key_exists($featureKey, $module->features())) {
                return $moduleKey;
            }
        }

        throw new NotFoundException("Unknown feature '{$featureKey}'.");
    }
}
