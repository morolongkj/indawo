<?php

namespace App\Auth\Services;

use App\Core\Auth\PermissionService;
use App\Core\Features\FeatureService;
use App\Core\Modules\ModuleService;
use App\Core\Modules\NavigationService;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Organisations\Services\OrganisationService;
use App\Modules\Users\Models\UserModel;

/**
 * Builds the "session profile" the frontend bootstraps from: who the user
 * is, their tenant, enabled modules, effective permissions, feature flags,
 * accessible branches and the module-aware navigation.
 */
final class SessionService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ModuleService $modules,
        private readonly PermissionService $permissions,
        private readonly FeatureService $features,
        private readonly SubscriptionService $subscriptions,
        private readonly NavigationService $navigation,
    ) {
    }

    public function tenantProfile(): array
    {
        $tenantId     = $this->context->requireTenantId();
        $subscription = $this->subscriptions->current($tenantId);

        return [
            'type'         => 'tenant',
            'user'         => UserModel::present($this->context->user()),
            'organisation' => OrganisationService::present($this->context->tenant()),
            'subscription' => $subscription === null ? null : [
                'status'        => $subscription['status'],
                'plan_code'     => $subscription['plan']['code'] ?? null,
                'plan_name'     => $subscription['plan']['name'] ?? null,
                'trial_ends_at' => $subscription['trial_ends_at'],
            ],
            'modules'      => $this->modules->enabledKeys($tenantId),
            'permissions'  => $this->permissions->effective(),
            'features'     => array_keys($this->features->enabledMap($tenantId)),
            'branches'     => array_map(
                static fn ($b) => ['id' => $b['id'], 'name' => $b['name'], 'code' => $b['code'], 'is_main' => (bool) (int) $b['is_main']],
                (new BranchModel())->where('is_active', 1)->orderBy('is_main', 'desc')->orderBy('name')->findAll(),
            ),
            'navigation'   => $this->navigation->navigation($tenantId),
            'settings'     => $this->navigation->settingsSections($tenantId),
        ];
    }

    public function platformProfile(): array
    {
        $admin = $this->context->user();

        return [
            'type' => 'platform',
            'user' => ['id' => $admin['id'], 'name' => $admin['name'], 'email' => $admin['email']],
        ];
    }
}
