<?php

namespace Tests\Feature;

use App\Modules\Branches\Models\BranchModel;
use App\Modules\Users\Models\RoleModel;
use Tests\Support\TestCase;

/**
 * RBAC: permission keys (not role names) gate every route; branch access
 * is respected; users cannot escalate their own privileges.
 *
 * @internal
 */
final class PermissionTest extends TestCase
{
    private array $t;
    private string $mainBranchId;
    private string $secondBranchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->createTenant('Perm Lodge');

        $this->mainBranchId   = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new BranchModel())->where('is_main', 1)->first()['id']);
        $this->secondBranchId = $this->json($this->api('post', 'branches', $this->t['token'], ['name' => 'Second', 'code' => 'SEC']))['data']['id'];
    }

    public function testUserWithoutPermissionIsForbidden(): void
    {
        $staff = $this->createUser($this->t['tenant'], 'staff', 'staff@perm.test');

        $this->assertApiError($this->api('get', 'branches', $staff['token']), 403, 'PERMISSION_DENIED');
        $this->assertApiError($this->api('post', 'users', $staff['token'], ['name' => 'X', 'email' => 'x@x.test', 'password' => 'Password!12345']), 403, 'PERMISSION_DENIED');
        $this->api('get', 'dashboard', $staff['token'])->assertStatus(200);
    }

    public function testNavigationOnlyContainsPermittedItems(): void
    {
        $staff = $this->createUser($this->t['tenant'], 'staff', 'staff@perm.test');
        $nav   = array_column($this->json($this->api('get', 'auth/me', $staff['token']))['data']['navigation'], 'key');

        // Staff hold operations.task.view, so their own task list is the only module entry.
        $this->assertSame(['dashboard', 'tasks'], $nav);
    }

    public function testBranchRestrictedUserOnlySeesOwnBranches(): void
    {
        $manager = $this->createUser($this->t['tenant'], 'branch_manager', 'mgr@perm.test', [$this->secondBranchId]);

        $branches = $this->json($this->api('get', 'branches', $manager['token']))['data'];
        $this->assertSame([$this->secondBranchId], array_column($branches, 'id'));
        $this->assertApiError($this->api('get', "branches/{$this->mainBranchId}", $manager['token']), 404);
        $this->assertApiError($this->api('put', "branches/{$this->mainBranchId}", $manager['token'], ['name' => 'Mine now']), 404);
    }

    public function testBranchRestrictedUserCannotGrantAllBranchesOrOtherBranches(): void
    {
        $role    = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new RoleModel())->where('slug', 'branch_manager')->first());
        $this->api('put', "roles/{$role['id']}", $this->t['token'], ['permissions' => ['user.*', 'branch.view', 'role.view']])->assertStatus(200);
        $manager = $this->createUser($this->t['tenant'], 'branch_manager', 'mgr@perm.test', [$this->secondBranchId]);

        $base = ['name' => 'New', 'email' => 'new@perm.test', 'password' => 'Password!12345'];
        $this->assertApiError($this->api('post', 'users', $manager['token'], [...$base, 'all_branches' => true]), 403, 'PRIVILEGE_ESCALATION');
        $this->assertApiError($this->api('post', 'users', $manager['token'], [...$base, 'all_branches' => false, 'branch_ids' => [$this->mainBranchId]]), 422);
        $this->api('post', 'users', $manager['token'], [...$base, 'all_branches' => false, 'branch_ids' => [$this->secondBranchId]])->assertStatus(201);
    }

    public function testCannotCreateRoleWithMorePermissionsThanYouHold(): void
    {
        $role = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new RoleModel())->where('slug', 'branch_manager')->first());
        $this->api('put', "roles/{$role['id']}", $this->t['token'], ['permissions' => ['role.view', 'role.manage', 'branch.view']])->assertStatus(200);
        $manager = $this->createUser($this->t['tenant'], 'branch_manager', 'mgr@perm.test');

        $this->assertApiError($this->api('post', 'roles', $manager['token'], ['name' => 'Super', 'permissions' => ['*']]), 403, 'PRIVILEGE_ESCALATION');
        $this->assertApiError($this->api('post', 'roles', $manager['token'], ['name' => 'Users', 'permissions' => ['user.delete']]), 403, 'PRIVILEGE_ESCALATION');
        $this->api('post', 'roles', $manager['token'], ['name' => 'Viewer', 'permissions' => ['branch.view']])->assertStatus(201);
    }

    public function testCannotAssignRoleWithMoreAccessThanYouHave(): void
    {
        $role = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new RoleModel())->where('slug', 'branch_manager')->first());
        $this->api('put', "roles/{$role['id']}", $this->t['token'], ['permissions' => ['user.*', 'role.view', 'branch.view']])->assertStatus(200);
        $manager = $this->createUser($this->t['tenant'], 'branch_manager', 'mgr@perm.test');
        $admin   = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new RoleModel())->where('slug', 'organisation_admin')->first());

        $this->assertApiError($this->api('post', 'users', $manager['token'], [
            'name' => 'Sneaky', 'email' => 'sneaky@perm.test', 'password' => 'Password!12345', 'role_ids' => [$admin['id']],
        ]), 403, 'PRIVILEGE_ESCALATION');
    }

    public function testUnknownPermissionsAreRejected(): void
    {
        $this->assertApiError($this->api('post', 'roles', $this->t['token'], ['name' => 'Bad', 'permissions' => ['does.not.exist']]), 422);
    }

    public function testOrganisationAdminRoleIsLockedAndSystemRolesNotDeletable(): void
    {
        $roles = array_column($this->json($this->api('get', 'roles', $this->t['token']))['data'], null, 'slug');

        $this->assertApiError($this->api('put', "roles/{$roles['organisation_admin']['id']}", $this->t['token'], ['permissions' => []]), 409, 'ROLE_LOCKED');
        $this->assertApiError($this->api('delete', "roles/{$roles['staff']['id']}", $this->t['token']), 409, 'ROLE_LOCKED');
    }

    public function testLastOrganisationAdminCannotBeRemoved(): void
    {
        $other = $this->createUser($this->t['tenant'], 'staff', 'other@perm.test');
        $this->assertApiError($this->api('put', "users/{$this->t['admin']['id']}", $this->t['token'], ['status' => 'disabled']), 409);
        $this->assertApiError($this->api('delete', "users/{$this->t['admin']['id']}", $this->t['token']), 409);
        $this->assertNotEmpty($other);
    }

    public function testRoleChangesTakeEffectImmediately(): void
    {
        $staff = $this->createUser($this->t['tenant'], 'staff', 'staff@perm.test');
        $role  = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new RoleModel())->where('slug', 'staff')->first());

        $this->assertApiError($this->api('get', 'branches', $staff['token']), 403);
        $this->api('put', "roles/{$role['id']}", $this->t['token'], ['permissions' => ['dashboard.view', 'branch.view']])->assertStatus(200);
        $this->api('get', 'branches', $staff['token'])->assertStatus(200);
    }

    public function testPermissionChangesAreAudited(): void
    {
        $role = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new RoleModel())->where('slug', 'staff')->first());
        $this->api('put', "roles/{$role['id']}", $this->t['token'], ['permissions' => ['dashboard.view', 'branch.view']]);

        $this->seeInDatabase('audit_logs', ['action' => 'role.permissions_changed', 'entity_id' => $role['id'], 'tenant_id' => $this->t['tenant']['id']]);
    }
}
