<?php

namespace Tests\Feature;

use App\Core\Exceptions\TenantScopeException;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Users\Models\RoleModel;
use App\Modules\Users\Models\UserModel;
use Tests\Support\TestCase;

/**
 * CRITICAL: Tenant A must NEVER read, change or delete Tenant B's data.
 *
 * @internal
 */
final class TenantIsolationTest extends TestCase
{
    private array $a;
    private array $b;
    private array $bBranch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->createTenant('Alpha Lodge');
        $this->b = $this->createTenant('Beta Venue');

        $this->bBranch = service('tenantContext')->runAs($this->b['tenant'], static fn () => (new BranchModel())->where('is_main', 1)->first());
    }

    // ---- Model level -------------------------------------------------------

    public function testScopedModelFailsClosedWithoutTenantContext(): void
    {
        service('tenantContext')->reset();
        $this->expectException(TenantScopeException::class);
        (new BranchModel())->findAll();
    }

    public function testScopedModelOnlyReturnsCurrentTenantRows(): void
    {
        $rows = service('tenantContext')->runAs($this->a['tenant'], static fn () => (new BranchModel())->findAll());

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertSame($this->a['tenant']['id'], $row['tenant_id']);
        }
    }

    public function testFindByIdOfOtherTenantReturnsNull(): void
    {
        $found = service('tenantContext')->runAs($this->a['tenant'], fn () => (new BranchModel())->find($this->bBranch['id']));

        $this->assertNull($found);
    }

    public function testUpdateAndDeleteCannotTouchOtherTenant(): void
    {
        service('tenantContext')->runAs($this->a['tenant'], function () {
            (new BranchModel())->update($this->bBranch['id'], ['name' => 'Hijacked']);
            (new BranchModel())->delete($this->bBranch['id']);
        });

        $row = $this->db->table('branches')->where('id', $this->bBranch['id'])->get()->getRowArray();
        $this->assertSame('Main Branch', $row['name']);
        $this->assertNull($row['deleted_at']);
    }

    public function testInsertWithForeignTenantIdIsRejected(): void
    {
        $this->expectException(TenantScopeException::class);

        service('tenantContext')->runAs($this->a['tenant'], fn () => (new BranchModel())->create([
            'tenant_id' => $this->b['tenant']['id'],
            'name'      => 'Sneaky',
            'code'      => 'SNK',
        ]));
    }

    public function testTenantIdCannotBeChangedByUpdate(): void
    {
        $aBranch = service('tenantContext')->runAs($this->a['tenant'], fn () => (new BranchModel())->first());
        service('tenantContext')->runAs($this->a['tenant'], fn () => (new BranchModel())->update($aBranch['id'], ['name' => 'Renamed', 'tenant_id' => $this->b['tenant']['id']]));

        $row = $this->db->table('branches')->where('id', $aBranch['id'])->get()->getRowArray();
        $this->assertSame($this->a['tenant']['id'], $row['tenant_id']);
        $this->assertSame('Renamed', $row['name']);
    }

    public function testCountsAreScoped(): void
    {
        $countA = service('tenantContext')->runAs($this->a['tenant'], static fn () => (new UserModel())->countAllResults());
        $total  = $this->db->table('users')->countAllResults();

        $this->assertSame(1, $countA);
        $this->assertSame(2, $total);
    }

    // ---- API level -----------------------------------------------------------

    public function testBranchListOnlyContainsOwnTenant(): void
    {
        $body = $this->json($this->api('get', 'branches', $this->a['token']));

        $this->assertNotEmpty($body['data']);
        foreach ($body['data'] as $branch) {
            $this->assertSame($this->a['tenant']['id'], $branch['tenant_id']);
        }
    }

    public function testCannotReadUpdateOrDeleteOtherTenantsBranch(): void
    {
        $id = $this->bBranch['id'];

        $this->assertApiError($this->api('get', "branches/{$id}", $this->a['token']), 404);
        $this->assertApiError($this->api('put', "branches/{$id}", $this->a['token'], ['name' => 'Hijacked']), 404);
        $this->assertApiError($this->api('delete', "branches/{$id}", $this->a['token']), 404);

        $row = $this->db->table('branches')->where('id', $id)->get()->getRowArray();
        $this->assertSame('Main Branch', $row['name']);
    }

    public function testCannotReadOrModifyOtherTenantsUsers(): void
    {
        $id = $this->b['admin']['id'];

        $this->assertApiError($this->api('get', "users/{$id}", $this->a['token']), 404);
        $this->assertApiError($this->api('put', "users/{$id}", $this->a['token'], ['name' => 'Hijacked']), 404);
        $this->assertApiError($this->api('delete', "users/{$id}", $this->a['token']), 404);

        $list = $this->json($this->api('get', 'users', $this->a['token']))['data'];
        $this->assertSame([$this->a['admin']['id']], array_column($list, 'id'));
    }

    public function testCannotUseOtherTenantsRolesOrBranches(): void
    {
        $bRole = service('tenantContext')->runAs($this->b['tenant'], static fn () => (new RoleModel())->where('slug', 'staff')->first());

        $this->assertApiError($this->api('post', 'users', $this->a['token'], [
            'name' => 'New Person', 'email' => 'new@alpha.test', 'password' => 'Password!12345',
            'role_ids' => [$bRole['id']],
        ]), 422);

        $this->assertApiError($this->api('post', 'users', $this->a['token'], [
            'name' => 'New Person', 'email' => 'new@alpha.test', 'password' => 'Password!12345',
            'all_branches' => false, 'branch_ids' => [$this->bBranch['id']],
        ]), 422);

        $this->assertApiError($this->api('get', "roles/{$bRole['id']}", $this->a['token']), 404);
    }

    public function testOrganisationEndpointReturnsOnlyOwnOrganisation(): void
    {
        $body = $this->json($this->api('get', 'organisation', $this->a['token']));
        $this->assertSame($this->a['tenant']['id'], $body['data']['id']);
    }

    public function testOrganisationCanConfigureItsOwnCurrency(): void
    {
        $updated = $this->json($this->api('put', 'organisation', $this->a['token'], ['currency' => 'usd']));
        $other   = $this->json($this->api('get', 'organisation', $this->b['token']));

        $this->assertSame('USD', $updated['data']['currency']);
        $this->assertSame('LSL', $other['data']['currency']);
    }

    public function testAuditLogIsTenantScoped(): void
    {
        $this->api('post', 'branches', $this->b['token'], ['name' => 'B Secret Branch', 'code' => 'BSB']);

        $logs = $this->json($this->api('get', 'audit-logs', $this->a['token']))['data'];
        foreach ($logs as $log) {
            $this->assertSame($this->a['tenant']['id'], $log['tenant_id']);
        }
        $this->assertNotContains('branch.created', array_column($logs, 'action'));
    }

    public function testSameEmailMayExistInTwoTenantsWithoutLeaking(): void
    {
        $this->api('post', 'users', $this->a['token'], ['name' => 'Shared', 'email' => 'shared@example.test', 'password' => 'Password!12345'])->assertStatus(201);
        $this->api('post', 'users', $this->b['token'], ['name' => 'Shared', 'email' => 'shared@example.test', 'password' => 'Password!12345'])->assertStatus(201);

        $search = $this->json($this->api('get', 'users?search=shared', $this->a['token']))['data'];
        $this->assertCount(1, $search);
        $this->assertSame($this->a['tenant']['id'], $search[0]['tenant_id']);
    }
}
