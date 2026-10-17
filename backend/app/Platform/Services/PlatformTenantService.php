<?php

namespace App\Platform\Services;

use App\Auth\Services\TokenService;
use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Modules\ModuleService;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Models\TenantModel;
use App\Modules\Organisations\Services\OrganisationService;

/**
 * Super-admin management of organisations: listing, status changes,
 * subscription changes, limit overrides and per-tenant module overrides.
 */
final class PlatformTenantService
{
    /** Allowed status transitions. */
    private const TRANSITIONS = [
        'trial'     => ['active', 'past_due', 'suspended', 'cancelled'],
        'active'    => ['past_due', 'suspended', 'cancelled'],
        'past_due'  => ['active', 'suspended', 'cancelled'],
        'suspended' => ['active', 'past_due', 'cancelled'],
        'cancelled' => ['active'],
    ];

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly ModuleService $modules,
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters): array
    {
        $model = new TenantModel();
        if (! empty($filters['status'])) {
            $model->where('status', $filters['status']);
        }

        $page = Paginator::paginate($model, $params, ['name', 'slug', 'email'], ['name', 'status', 'created_at', 'trial_ends_at'], 'created_at');
        $ids  = array_column($page['items'], 'id');

        $counts = $ids === [] ? [] : array_column(
            db_connect()->table('users')->select('tenant_id, COUNT(*) AS c')->whereIn('tenant_id', $ids)->where('deleted_at', null)->groupBy('tenant_id')->get()->getResultArray(),
            'c',
            'tenant_id',
        );

        $page['items'] = array_map(function (array $tenant) use ($counts) {
            $sub = $this->subscriptions->current($tenant['id']);

            return [
                ...OrganisationService::present($tenant),
                'created_at'  => $tenant['created_at'],
                'users_count' => (int) ($counts[$tenant['id']] ?? 0),
                'plan'        => $sub ? ['code' => $sub['plan']['code'] ?? null, 'name' => $sub['plan']['name'] ?? null] : null,
            ];
        }, $page['items']);

        return $page;
    }

    public function find(string $id): array
    {
        $tenant = (new TenantModel())->find($id) ?? throw new NotFoundException('Organisation not found.');

        return [
            ...OrganisationService::present($tenant),
            'created_at'  => $tenant['created_at'],
            'subscription'=> $this->subscriptions->summary($id),
            'modules'     => $this->modules->catalogFor($id),
        ];
    }

    public function update(string $id, array $data): array
    {
        $tenant = (new TenantModel())->find($id) ?? throw new NotFoundException('Organisation not found.');
        $data   = array_intersect_key($data, array_flip(['name', 'legal_name', 'email', 'phone', 'website', 'country', 'currency', 'timezone']));

        (new TenantModel())->update($id, $data);
        $this->audit->log('tenant.updated', 'tenant', $id, array_intersect_key($tenant, $data), $data, tenantId: $id);

        return $this->find($id);
    }

    public function changeStatus(string $id, string $status, ?string $reason = null): array
    {
        $tenant = (new TenantModel())->find($id) ?? throw new NotFoundException('Organisation not found.');
        $from   = $tenant['status'];

        if ($from === $status) {
            return $this->find($id);
        }
        if (! in_array($status, self::TRANSITIONS[$from] ?? [], true)) {
            throw new ConflictException("Cannot change status from {$from} to {$status}.", [], 'INVALID_STATUS_TRANSITION');
        }

        $update = ['status' => $status];
        $now    = date('Y-m-d H:i:s');
        if ($status === 'suspended') {
            $update['suspended_at'] = $now;
        }
        if ($status === 'cancelled') {
            $update['cancelled_at'] = $now;
        }
        (new TenantModel())->update($id, $update);

        if (in_array($status, ['suspended', 'cancelled'], true)) {
            // Sign everyone out immediately.
            db_connect()->table('refresh_tokens')->where('tenant_id', $id)->where('revoked_at', null)->update(['revoked_at' => $now]);
        }

        $this->audit->log('tenant.status_changed', 'tenant', $id, ['status' => $from], ['status' => $status], ['reason' => $reason], tenantId: $id);

        return $this->find($id);
    }

    public function changeSubscription(string $id, array $data): array
    {
        (new TenantModel())->find($id) ?? throw new NotFoundException('Organisation not found.');

        $this->subscriptions->subscribe($id, $data['plan_id'], [
            'trial_days'    => (int) ($data['trial_days'] ?? 0),
            'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
            'notes'         => $data['notes'] ?? null,
        ]);

        $disabled = $this->modules->reconcileWithPlan($id);
        if (filter_var($data['enable_plan_modules'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
            $this->modules->enableAllEntitled($id);
        }

        return [...$this->find($id), 'modules_disabled' => $disabled];
    }

    public function updateLimits(string $id, array $overrides): array
    {
        $this->subscriptions->updateLimitOverrides($id, $overrides);

        return $this->find($id);
    }

    public function enableModule(string $id, string $moduleKey, bool $withDependencies, bool $outsidePlan): array
    {
        $this->modules->enable($id, $moduleKey, $withDependencies, $outsidePlan);

        return $this->modules->catalogFor($id);
    }

    public function disableModule(string $id, string $moduleKey, bool $cascade): array
    {
        $this->modules->disable($id, $moduleKey, $cascade);

        return $this->modules->catalogFor($id);
    }
}
