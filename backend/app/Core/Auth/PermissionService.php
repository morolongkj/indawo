<?php

namespace App\Core\Auth;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Modules\ModuleService;
use App\Core\Tenancy\TenantContext;
use App\Modules\Users\Models\RolePermissionModel;
use App\Modules\Users\Models\UserRoleModel;

/**
 * Permission checks for tenant users. Access is always decided by permission
 * keys (never role names). A permission only counts while the module that
 * owns it is enabled, so disabling a module instantly revokes its rights.
 *
 * Grants support wildcards: "*" (everything) and "branch.*" (prefix).
 */
final class PermissionService
{
    /** @var array<string, list<string>> userId => raw grants (request cache) */
    private array $grants = [];

    public function __construct(
        private readonly TenantContext $context,
        private readonly ModuleService $modules,
    ) {
    }

    public function has(string $permission, ?string $userId = null, ?string $tenantId = null): bool
    {
        $explicitUser = $userId !== null;
        $tenantId   ??= $this->context->tenantId();
        $userId     ??= $this->context->userId();

        if ($tenantId === null || $userId === null) {
            return false;
        }
        // Platform admins / system code never pass tenant permission checks implicitly.
        if (! $explicitUser && ! $this->context->isTenantUser()) {
            return false;
        }

        $module = $this->modules->registry()->moduleForPermission($permission);
        if ($module === null || ! $this->modules->isEnabled($module, $tenantId)) {
            return false;
        }

        return $this->matches($permission, $this->grantsFor($userId, $tenantId));
    }

    public function require(string $permission): void
    {
        if (! $this->has($permission)) {
            throw new ForbiddenException('You do not have permission to perform this action.', [
                'permission' => $permission,
            ], 'PERMISSION_DENIED');
        }
    }

    public function hasAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->has($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Concrete permission keys the user effectively holds (wildcards expanded,
     * disabled modules removed). Sent to the frontend for UI decisions.
     *
     * @return list<string>
     */
    public function effective(?string $userId = null, ?string $tenantId = null): array
    {
        $tenantId ??= $this->context->requireTenantId();
        $userId   ??= $this->context->userId();
        $grants   = $this->grantsFor($userId, $tenantId);

        $out = [];
        foreach ($this->availableKeys($tenantId) as $key) {
            if ($this->matches($key, $grants)) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * Permissions of enabled modules, grouped by module (role editor).
     */
    public function catalog(?string $tenantId = null): array
    {
        $tenantId ??= $this->context->requireTenantId();
        $groups   = [];

        foreach ($this->modules->registry()->all() as $key => $module) {
            if (! $this->modules->isEnabled($key, $tenantId) || $module->permissions() === []) {
                continue;
            }
            $groups[] = [
                'module_key'  => $key,
                'module_name' => $module->name(),
                'permissions' => array_map(
                    static fn ($perm, $desc) => ['key' => $perm, 'description' => $desc],
                    array_keys($module->permissions()),
                    array_values($module->permissions()),
                ),
            ];
        }

        return $groups;
    }

    /** True when the grant list is valid: known keys or wildcards. */
    public function isGrantable(string $grant): bool
    {
        if ($grant === '*') {
            return true;
        }
        if (str_ends_with($grant, '.*')) {
            return true;
        }

        return $this->modules->registry()->moduleForPermission($grant) !== null;
    }

    /**
     * Privilege-escalation guard: may the current user hand out $grant (to a
     * role)? Only grants the actor already holds can be delegated; wildcards
     * require an equal-or-broader wildcard.
     */
    public function canDelegate(string $grant): bool
    {
        $actorGrants = $this->grantsFor($this->context->userId(), $this->context->requireTenantId());

        if (in_array('*', $actorGrants, true)) {
            return true;
        }
        if ($grant === '*') {
            return false;
        }
        if (str_ends_with($grant, '.*')) {
            $prefix = substr($grant, 0, -1);
            foreach ($actorGrants as $actorGrant) {
                if (str_ends_with($actorGrant, '.*') && str_starts_with($prefix, substr($actorGrant, 0, -1))) {
                    return true;
                }
            }

            return false;
        }

        return $this->matches($grant, $actorGrants);
    }

    public function forget(?string $userId = null): void
    {
        if ($userId === null) {
            $this->grants = [];
        } else {
            unset($this->grants[$userId]);
        }
    }

    /** @return list<string> */
    private function availableKeys(string $tenantId): array
    {
        $keys = [];
        foreach ($this->modules->registry()->all() as $key => $module) {
            if ($this->modules->isEnabled($key, $tenantId)) {
                array_push($keys, ...array_keys($module->permissions()));
            }
        }

        return $keys;
    }

    /** @return list<string> */
    private function grantsFor(?string $userId, string $tenantId): array
    {
        if ($userId === null) {
            return [];
        }
        if (isset($this->grants[$userId])) {
            return $this->grants[$userId];
        }

        $roleIds = array_column((new UserRoleModel())->forTenant($tenantId)->where('user_id', $userId)->findAll(), 'role_id');
        if ($roleIds === []) {
            return $this->grants[$userId] = [];
        }

        $rows = (new RolePermissionModel())->forTenant($tenantId)->whereIn('role_id', $roleIds)->findAll();

        return $this->grants[$userId] = array_values(array_unique(array_column($rows, 'permission_key')));
    }

    /** @param list<string> $grants */
    private function matches(string $permission, array $grants): bool
    {
        foreach ($grants as $grant) {
            if ($grant === '*' || $grant === $permission) {
                return true;
            }
            if (str_ends_with($grant, '.*') && str_starts_with($permission, substr($grant, 0, -1))) {
                return true;
            }
        }

        return false;
    }
}
