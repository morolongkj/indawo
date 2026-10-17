<?php

namespace App\Modules\Users\Services;

use App\Auth\Services\AuthService;
use App\Auth\Services\TokenService;
use App\Core\Audit\AuditService;
use App\Core\Auth\JwtService;
use App\Core\Auth\PermissionService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Support\Input;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Users\Models\RoleModel;
use App\Modules\Users\Models\UserBranchModel;
use App\Modules\Users\Models\UserModel;
use App\Modules\Users\Models\UserRoleModel;

/**
 * Staff user management. Enforces plan limits, branch scoping (a
 * branch-restricted manager only manages users within their branches) and
 * privilege-escalation rules (no granting more than you hold).
 */
final class UserService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly PermissionService $permissions,
        private readonly RoleService $roles,
        private readonly TokenService $tokens,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new UserModel();

        if (! empty($filters['status'])) {
            $model->where('status', $filters['status']);
        }
        if (! empty($filters['role_id'])) {
            $ids = array_column((new UserRoleModel())->where('role_id', $filters['role_id'])->findAll(), 'user_id');
            $model->whereIn('id', $ids === [] ? [''] : $ids);
        }
        if (! empty($filters['branch_id'])) {
            $ids = array_column((new UserBranchModel())->where('branch_id', $filters['branch_id'])->findAll(), 'user_id');
            $model->groupStart()->where('all_branches', 1)->orWhereIn('id', $ids === [] ? [''] : $ids)->groupEnd();
        }
        $this->applyBranchVisibility($model);

        $page          = Paginator::paginate($model, $params, ['name', 'email', 'job_title'], ['name', 'email', 'status', 'last_login_at', 'created_at'], 'name');
        $page['items'] = $this->presentMany($page['items']);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)])[0];
    }

    public function create(array $data): array
    {
        $this->subscriptions->assertWithinLimit($this->context->requireTenantId(), 'users');

        $email = strtolower(trim($data['email']));
        $this->assertEmailAvailable($email);

        $roleIds = $data['role_ids'] ?? [];
        $this->roles->assertAssignable($roleIds);
        [$allBranches, $branchIds] = $this->checkedBranchAccess($data);

        $id = (new UserModel())->create([
            'name'          => trim($data['name']),
            'email'         => $email,
            'phone'         => $data['phone'] ?? null,
            'job_title'     => $data['job_title'] ?? null,
            'password_hash' => AuthService::hashPassword($data['password']),
            'status'        => $data['status'] ?? 'active',
            'all_branches'  => $allBranches,
        ]);
        $this->syncRoles($id, $roleIds);
        $this->syncBranches($id, $branchIds);

        $this->audit->log('user.created', 'user', $id, null, [
            'name' => $data['name'], 'email' => $email, 'role_ids' => $roleIds, 'all_branches' => $allBranches, 'branch_ids' => $branchIds,
        ]);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $user   = $this->load($id);
        $before = $this->find($id);
        $isSelf = $id === $this->context->userId();
        $update = array_intersect_key($data, array_flip(['name', 'phone', 'job_title', 'status']));

        if (isset($data['email'])) {
            $email = strtolower(trim($data['email']));
            if ($email !== $user['email']) {
                $this->assertEmailAvailable($email, $id);
                $update['email'] = $email;
            }
        }
        if ($isSelf && isset($update['status']) && $update['status'] !== 'active') {
            throw new ConflictException('You cannot disable your own account.');
        }
        if (! empty($data['password'])) {
            $update['password_hash']       = AuthService::hashPassword($data['password']);
            $update['password_changed_at'] = date('Y-m-d H:i:s');
        }

        if (array_key_exists('all_branches', $data) || array_key_exists('branch_ids', $data)) {
            [$allBranches, $branchIds] = $this->checkedBranchAccess([
                'all_branches' => $data['all_branches'] ?? $before['all_branches'],
                'branch_ids'   => $data['branch_ids'] ?? $before['branch_ids'],
            ]);
            $update['all_branches'] = $allBranches;
        }

        if (array_key_exists('role_ids', $data)) {
            if ($isSelf) {
                throw new ConflictException('You cannot change your own roles.');
            }
            // The actor must be able to grant both the removed and the added roles.
            $this->roles->assertAssignable(array_values(array_unique([...$before['role_ids'], ...$data['role_ids']])));
        }

        $this->assertNotRemovingLastAdmin($id, $data);

        if ($update !== []) {
            (new UserModel())->update($id, $update);
        }
        if (array_key_exists('role_ids', $data)) {
            $this->syncRoles($id, $data['role_ids']);
        }
        if (isset($branchIds)) {
            $this->syncBranches($id, $update['all_branches'] ? [] : $branchIds);
        }

        if (($update['status'] ?? 'active') !== 'active' || isset($update['password_hash'])) {
            $this->tokens->revokeAllFor(JwtService::TYPE_USER, $id);
        }

        $this->permissions->forget($id);
        $after = $this->find($id);
        $this->audit->log(
            array_key_exists('role_ids', $data) && $before['role_ids'] !== $after['role_ids'] ? 'user.roles_changed' : 'user.updated',
            'user',
            $id,
            array_intersect_key($before, array_flip(['name', 'email', 'status', 'role_ids', 'all_branches', 'branch_ids'])),
            array_intersect_key($after, array_flip(['name', 'email', 'status', 'role_ids', 'all_branches', 'branch_ids'])) + (isset($update['password_hash']) ? ['password' => 'changed'] : []),
        );

        return $after;
    }

    public function delete(string $id): void
    {
        $user = $this->load($id);
        if ($id === $this->context->userId()) {
            throw new ConflictException('You cannot delete your own account.');
        }
        $this->assertNotRemovingLastAdmin($id, ['status' => 'deleted']);

        // Free the email for re-use while keeping history for the audit trail.
        (new UserModel())->update($id, ['email' => 'deleted+' . substr($id, -12) . '+' . $user['email'], 'status' => 'disabled']);
        (new UserModel())->delete($id);
        $this->tokens->revokeAllFor(JwtService::TYPE_USER, $id);

        $this->audit->log('user.deleted', 'user', $id, ['name' => $user['name'], 'email' => $user['email']]);
    }

    private function load(string $id): array
    {
        $model = new UserModel();
        $this->applyBranchVisibility($model);

        return $model->find($id) ?? throw new NotFoundException('User not found.');
    }

    /**
     * Branch-restricted actors only see users who share at least one of
     * their branches (users with all-branch access are outside their scope).
     */
    private function applyBranchVisibility(UserModel $model): void
    {
        $actorBranches = $this->context->branchIds();
        if ($actorBranches === null) {
            return;
        }

        $ids = $actorBranches === [] ? [] : array_column(
            (new UserBranchModel())->whereIn('branch_id', $actorBranches)->findAll(),
            'user_id',
        );
        $ids[] = (string) $this->context->userId();
        $model->whereIn('users.id', array_values(array_unique($ids)));
    }

    /** @return array{int, list<string>} */
    private function checkedBranchAccess(array $data): array
    {
        $allBranches   = Input::flag($data['all_branches'] ?? true);
        $branchIds     = array_values(array_unique($data['branch_ids'] ?? []));
        $actorBranches = $this->context->branchIds();

        if ($allBranches) {
            if ($actorBranches !== null) {
                throw new ForbiddenException('You cannot grant access to all branches.', [], 'PRIVILEGE_ESCALATION');
            }

            return [1, []];
        }

        if ($branchIds === []) {
            throw new ValidationException('Select at least one branch.', ['branch_ids' => 'Select at least one branch.']);
        }

        // Branch ids must belong to this tenant (scoped model) and be within the actor's reach.
        $found = (new BranchModel())->whereIn('id', $branchIds)->findAll();
        if (count($found) !== count($branchIds)) {
            throw new ValidationException('One or more branches are invalid.', ['branch_ids' => 'One or more branches are invalid.']);
        }

        return [0, $branchIds];
    }

    private function assertEmailAvailable(string $email, ?string $ignoreId = null): void
    {
        $model = (new UserModel())->withDeleted()->where('email', $email);
        if ($ignoreId !== null) {
            $model->where('id !=', $ignoreId);
        }
        if ($model->countAllResults() > 0) {
            throw new ConflictException('A user with this email already exists.', ['email' => 'Email is already in use.'], 'EMAIL_TAKEN');
        }
    }

    /**
     * The organisation must always keep at least one active Organisation Admin.
     */
    private function assertNotRemovingLastAdmin(string $userId, array $change): void
    {
        $adminRole = (new RoleModel())->where('slug', 'organisation_admin')->first();
        if ($adminRole === null) {
            return;
        }
        $adminUserIds = array_column((new UserRoleModel())->where('role_id', $adminRole['id'])->findAll(), 'user_id');
        if (! in_array($userId, $adminUserIds, true)) {
            return;
        }

        $losesAdmin = (isset($change['role_ids']) && ! in_array($adminRole['id'], $change['role_ids'], true))
            || (isset($change['status']) && $change['status'] !== 'active');
        if (! $losesAdmin) {
            return;
        }

        $activeAdmins = (new UserModel())->whereIn('id', $adminUserIds)->where('status', 'active')->countAllResults();
        if ($activeAdmins <= 1) {
            throw new ConflictException('At least one active Organisation Admin is required.', [], 'LAST_ADMIN');
        }
    }

    private function syncRoles(string $userId, array $roleIds): void
    {
        (new UserRoleModel())->where('user_id', $userId)->delete();
        foreach (array_unique($roleIds) as $roleId) {
            (new UserRoleModel())->insert(['user_id' => $userId, 'role_id' => $roleId]);
        }
    }

    private function syncBranches(string $userId, array $branchIds): void
    {
        (new UserBranchModel())->where('user_id', $userId)->delete();
        foreach (array_unique($branchIds) as $branchId) {
            (new UserBranchModel())->insert(['user_id' => $userId, 'branch_id' => $branchId]);
        }
    }

    /** @param list<array> $users */
    private function presentMany(array $users): array
    {
        if ($users === []) {
            return [];
        }
        $ids      = array_column($users, 'id');
        $roles    = array_column((new RoleModel())->findAll(), null, 'id');
        $userRole = (new UserRoleModel())->whereIn('user_id', $ids)->findAll();
        $branches = (new UserBranchModel())->whereIn('user_id', $ids)->findAll();

        return array_map(static function (array $user) use ($roles, $userRole, $branches) {
            $roleIds   = array_values(array_column(array_filter($userRole, static fn ($r) => $r['user_id'] === $user['id']), 'role_id'));
            $branchIds = array_values(array_column(array_filter($branches, static fn ($b) => $b['user_id'] === $user['id']), 'branch_id'));

            return [
                ...UserModel::present($user),
                'role_ids'   => $roleIds,
                'roles'      => array_values(array_map(static fn ($id) => ['id' => $id, 'name' => $roles[$id]['name'] ?? '?'], $roleIds)),
                'branch_ids' => $branchIds,
            ];
        }, $users);
    }
}
