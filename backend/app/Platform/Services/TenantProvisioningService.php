<?php

namespace App\Platform\Services;

use App\Auth\Services\AuthService;
use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Modules\ModuleService;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Models\PlatformSettingModel;
use App\Models\SubscriptionPlanModel;
use App\Models\TenantModel;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Users\Models\RoleModel;
use App\Modules\Users\Models\RolePermissionModel;
use App\Modules\Users\Models\UserModel;
use App\Modules\Users\Models\UserRoleModel;
use Config\Indawo;

/**
 * Creates a fully working organisation in one transaction:
 * tenant -> subscription (trial or paid) -> modules from plan -> system
 * roles -> main branch -> first admin user.
 *
 * Used by self-service signup and by the super-admin "create organisation".
 */
final class TenantProvisioningService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly ModuleService $modules,
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * @param array{
     *   name:string, slug?:string, email?:string, phone?:string, country?:string, currency?:string, timezone?:string,
     *   plan_code?:string, plan_id?:string, trial_days?:int|null,
     *   admin: array{name:string, email:string, password:string},
     *   branch_name?:string
     * } $data
     *
     * @return array{tenant: array, admin: array}
     */
    public function provision(array $data): array
    {
        $settings = (new PlatformSettingModel())->all();
        $plans    = new SubscriptionPlanModel();

        $plan = isset($data['plan_id'])
            ? $plans->find($data['plan_id'])
            : $plans->where('code', $data['plan_code'] ?? $settings['default_plan_code'])->where('is_active', 1)->first();
        if ($plan === null) {
            throw new NotFoundException('Subscription plan not found.');
        }

        $slug = $this->uniqueSlug($data['slug'] ?? $data['name'], isset($data['slug']));
        $db   = db_connect();
        $db->transException(true)->transStart();

        try {
            $tenants  = new TenantModel();
            $tenantId = $tenants->create([
                'name'     => trim($data['name']),
                'slug'     => $slug,
                'email'    => $data['email'] ?? $data['admin']['email'],
                'phone'    => $data['phone'] ?? null,
                'country'  => $data['country'] ?? 'LS',
                'currency' => $data['currency'] ?? 'LSL',
                'timezone' => $data['timezone'] ?? 'Africa/Maseru',
                'status'   => 'active',
                'branding' => ['primary_color' => '#1f3a5f', 'secondary_color' => '#c8a96a'],
                'settings' => [],
            ]);
            $tenant = $tenants->find($tenantId);

            $admin = $this->context->runAs($tenant, function () use ($tenant, $plan, $data, $settings) {
                $trialDays = array_key_exists('trial_days', $data) ? (int) $data['trial_days'] : (int) ($plan['trial_days'] ?: $settings['default_trial_days']);
                $this->subscriptions->subscribe($tenant['id'], $plan['id'], ['trial_days' => $trialDays]);
                $this->modules->enableAllEntitled($tenant['id']);

                $roleIds  = $this->seedSystemRoles();
                $branchId = (new BranchModel())->create([
                    'name'      => $data['branch_name'] ?? 'Main Branch',
                    'code'      => 'MAIN',
                    'is_main'   => 1,
                    'is_active' => 1,
                    'country'   => $tenant['country'],
                    'timezone'  => $tenant['timezone'],
                ]);

                $users   = new UserModel();
                $adminId = $users->create([
                    'name'          => trim($data['admin']['name']),
                    'email'         => strtolower(trim($data['admin']['email'])),
                    'password_hash' => AuthService::hashPassword($data['admin']['password']),
                    'status'        => 'active',
                    'all_branches'  => 1,
                ]);
                (new UserRoleModel())->insert(['user_id' => $adminId, 'role_id' => $roleIds['organisation_admin']]);

                return UserModel::present($users->find($adminId));
            });

            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $tenant = (new TenantModel())->find($tenantId);
        $this->audit->log('tenant.created', 'tenant', $tenantId, null, [
            'name' => $tenant['name'], 'slug' => $tenant['slug'], 'plan' => $plan['code'],
        ], tenantId: $tenantId);

        return ['tenant' => $tenant, 'admin' => $admin];
    }

    /**
     * Seeds the role templates from Config\Indawo into the current tenant.
     *
     * @return array<string, string> template key => role id
     */
    public function seedSystemRoles(): array
    {
        $roles = new RoleModel();
        $perms = new RolePermissionModel();
        $ids   = [];

        foreach (config(Indawo::class)->roleTemplates as $slug => $template) {
            $existing = $roles->where('slug', $slug)->first();
            if ($existing !== null) {
                $ids[$slug] = $existing['id'];

                continue;
            }

            $ids[$slug] = $roles->create([
                'name'        => $template['name'],
                'slug'        => $slug,
                'description' => $template['description'],
                'is_system'   => 1,
            ]);
            foreach ($template['permissions'] as $permission) {
                $perms->insert(['role_id' => $ids[$slug], 'permission_key' => $permission]);
            }
        }

        return $ids;
    }

    public function uniqueSlug(string $value, bool $strict = false): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)) ?? '', '-');
        $base = substr($base, 0, 60) ?: 'organisation';

        if (in_array($base, self::RESERVED_SLUGS, true)) {
            if ($strict) {
                throw new ValidationException('This URL name is reserved.', ['slug' => 'This URL name is reserved.']);
            }
            $base .= '-org';
        }

        $model = (new TenantModel())->withDeleted();
        if ($model->where('slug', $base)->countAllResults() === 0) {
            return $base;
        }
        if ($strict) {
            throw new ConflictException('This URL name is already taken.', ['slug' => 'This URL name is already taken.'], 'SLUG_TAKEN');
        }

        for ($i = 2; ; $i++) {
            $candidate = $base . '-' . $i;
            if ((new TenantModel())->withDeleted()->where('slug', $candidate)->countAllResults() === 0) {
                return $candidate;
            }
        }
    }

    /** Slugs that would clash with application routes on indawo.com/{slug}. */
    private const RESERVED_SLUGS = [
        'api', 'admin', 'platform', 'login', 'logout', 'register', 'signup', 'app', 'auth', 'dashboard',
        'settings', 'public', 'www', 'help', 'support', 'docs', 'assets', 'static', 'marketplace', 'book',
    ];
}
