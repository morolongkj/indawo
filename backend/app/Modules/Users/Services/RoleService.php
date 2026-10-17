<?php

namespace App\Modules\Users\Services;

use App\Core\Audit\AuditService;
use App\Core\Auth\PermissionService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Modules\Users\Models\RoleModel;
use App\Modules\Users\Models\RolePermissionModel;
use App\Modules\Users\Models\UserRoleModel;

final class RoleService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AuditService $audit,
    ) {
    }

    public function all(): array
    {
        $roles      = (new RoleModel())->orderBy('is_system', 'desc')->orderBy('name')->findAll();
        $grants     = $this->grantsByRole();
        $userCounts = array_count_values(array_column((new UserRoleModel())->findAll(), 'role_id'));

        return array_map(fn ($role) => $this->present($role, $grants[$role['id']] ?? [], $userCounts[$role['id']] ?? 0), $roles);
    }

    public function find(string $id): array
    {
        $role = (new RoleModel())->find($id) ?? throw new NotFoundException('Role not found.');

        return $this->present(
            $role,
            $this->grantsByRole()[$id] ?? [],
            (new UserRoleModel())->where('role_id', $id)->countAllResults(),
        );
    }

    public function create(array $data): array
    {
        $grants = $this->checkedGrants($data['permissions'] ?? []);
        $slug   = $this->uniqueSlug($data['name']);

        $roleId = (new RoleModel())->create([
            'name'        => trim($data['name']),
            'slug'        => $slug,
            'description' => $data['description'] ?? null,
            'is_system'   => 0,
        ]);
        $this->syncGrants($roleId, $grants);

        $this->audit->log('role.created', 'role', $roleId, null, ['name' => $data['name'], 'permissions' => $grants]);

        return $this->find($roleId);
    }

    public function update(string $id, array $data): array
    {
        $model = new RoleModel();
        $role  = $model->find($id) ?? throw new NotFoundException('Role not found.');

        if ($role['slug'] === 'organisation_admin') {
            throw new ConflictException('The Organisation Admin role always has full access and cannot be changed.', [], 'ROLE_LOCKED');
        }

        $old = $this->grantsByRole()[$id] ?? [];
        // Removing permissions also counts as "managing" them: actors may only
        // edit roles whose existing grants they could have granted themselves.
        $this->checkedGrants($old);

        $update = array_intersect_key($data, array_flip(['name', 'description']));
        if ($update !== []) {
            $model->update($id, $update);
        }

        if (array_key_exists('permissions', $data)) {
            $grants = $this->checkedGrants($data['permissions']);
            $this->syncGrants($id, $grants);
            $this->audit->log('role.permissions_changed', 'role', $id, ['permissions' => $old], ['permissions' => $grants]);
        }
        if ($update !== []) {
            $this->audit->log('role.updated', 'role', $id, array_intersect_key($role, $update), $update);
        }

        $this->permissions->forget();

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $role = (new RoleModel())->find($id) ?? throw new NotFoundException('Role not found.');

        if ((int) $role['is_system'] === 1) {
            throw new ConflictException('System roles cannot be deleted.', [], 'ROLE_LOCKED');
        }
        if ((new UserRoleModel())->where('role_id', $id)->countAllResults() > 0) {
            throw new ConflictException('This role is assigned to users. Reassign them first.', [], 'ROLE_IN_USE');
        }

        (new RolePermissionModel())->where('role_id', $id)->delete();
        (new RoleModel())->delete($id);
        $this->permissions->forget();
        $this->audit->log('role.deleted', 'role', $id, ['name' => $role['name']]);
    }

    /**
     * Ensure every role id exists in this tenant and the actor may assign it.
     *
     * @param list<string> $roleIds
     */
    public function assertAssignable(array $roleIds): void
    {
        if ($roleIds === []) {
            return;
        }
        $found = (new RoleModel())->whereIn('id', $roleIds)->findAll();
        if (count($found) !== count(array_unique($roleIds))) {
            throw new ValidationException('One or more roles are invalid.', ['role_ids' => 'One or more roles are invalid.']);
        }

        $grants = $this->grantsByRole();
        foreach ($roleIds as $roleId) {
            foreach ($grants[$roleId] ?? [] as $grant) {
                if (! $this->permissions->canDelegate($grant)) {
                    throw new ForbiddenException('You cannot assign a role with more access than you have.', [], 'PRIVILEGE_ESCALATION');
                }
            }
        }
    }

    /** @return array<string, list<string>> roleId => grants */
    private function grantsByRole(): array
    {
        $out = [];
        foreach ((new RolePermissionModel())->findAll() as $row) {
            $out[$row['role_id']][] = $row['permission_key'];
        }

        return $out;
    }

    /** @return list<string> */
    private function checkedGrants(array $grants): array
    {
        $grants = array_values(array_unique(array_filter(array_map('trim', $grants))));
        foreach ($grants as $grant) {
            if (! $this->permissions->isGrantable($grant)) {
                throw new ValidationException("Unknown permission '{$grant}'.", ['permissions' => "Unknown permission '{$grant}'."]);
            }
            if (! $this->permissions->canDelegate($grant)) {
                throw new ForbiddenException("You cannot grant '{$grant}' because you do not hold it.", [], 'PRIVILEGE_ESCALATION');
            }
        }

        return $grants;
    }

    private function syncGrants(string $roleId, array $grants): void
    {
        $model = new RolePermissionModel();
        $model->where('role_id', $roleId)->delete();
        foreach ($grants as $grant) {
            (new RolePermissionModel())->insert(['role_id' => $roleId, 'permission_key' => $grant]);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)) ?? '', '_') ?: 'role';
        $slug = $base;
        for ($i = 2; (new RoleModel())->where('slug', $slug)->countAllResults() > 0; $i++) {
            $slug = $base . '_' . $i;
        }

        return $slug;
    }

    private function present(array $role, array $grants, int $userCount): array
    {
        return [
            'id'          => $role['id'],
            'name'        => $role['name'],
            'slug'        => $role['slug'],
            'description' => $role['description'],
            'is_system'   => (bool) (int) $role['is_system'],
            'is_locked'   => $role['slug'] === 'organisation_admin',
            'permissions' => $grants,
            'users_count' => $userCount,
        ];
    }
}
