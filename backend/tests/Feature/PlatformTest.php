<?php

namespace Tests\Feature;

use App\Database\Seeds\PlatformSeeder;
use App\Models\SubscriptionPlanModel;
use Tests\Support\TestCase;

/**
 * SaaS super admin: organisations, plans, limits, status and settings.
 *
 * @internal
 */
final class PlatformTest extends TestCase
{
    public function testPlatformLogin(): void
    {
        $response = $this->api('post', 'auth/platform/login', null, ['email' => PlatformSeeder::ADMIN_EMAIL, 'password' => PlatformSeeder::ADMIN_PASSWORD]);
        $token    = $this->expect($response, 200)['data']['access_token'];

        $this->api('get', 'platform/dashboard', $token)->assertStatus(200);
    }

    public function testSuperAdminProvisionsOrganisation(): void
    {
        $plan     = (new SubscriptionPlanModel())->where('code', 'professional')->first();
        $response = $this->api('post', 'platform/tenants', $this->platformToken(), [
            'name' => 'Leribe Guesthouse', 'plan_id' => $plan['id'], 'trial_days' => 30,
            'admin_name' => 'Owner', 'admin_email' => 'owner@leribe.test', 'admin_password' => 'Password!12345',
        ]);
        $data = $this->expect($response, 201)['data'];

        $this->assertSame('leribe-guesthouse', $data['slug']);
        $this->assertSame('trial', $data['status']);
        $this->assertSame('professional', $data['subscription']['subscription']['plan']['code']);

        $this->api('post', 'auth/login', null, ['email' => 'owner@leribe.test', 'password' => 'Password!12345'])->assertStatus(200);
    }

    public function testSlugsAreUniqueAndReservedSlugsRejected(): void
    {
        $a = $this->createTenant('Same Name');
        $b = $this->createTenant('Same Name');
        $this->assertNotSame($a['tenant']['slug'], $b['tenant']['slug']);

        $plan = (new SubscriptionPlanModel())->where('code', 'starter')->first();
        $this->assertApiError($this->api('post', 'platform/tenants', $this->platformToken(), [
            'name' => 'Api', 'slug' => 'api', 'plan_id' => $plan['id'],
            'admin_name' => 'X', 'admin_email' => 'x@api.test', 'admin_password' => 'Password!12345',
        ]), 422);
    }

    public function testSuspendingTenantLocksItOut(): void
    {
        $t = $this->createTenant('Doomed Hall');
        $this->api('post', "platform/tenants/{$t['tenant']['id']}/status", $this->platformToken(), ['status' => 'suspended', 'reason' => 'Non-payment'])->assertStatus(200);

        $this->assertApiError($this->api('get', 'branches', $t['token']), 403, 'TENANT_INACTIVE');
        $this->seeInDatabase('audit_logs', ['action' => 'tenant.status_changed', 'tenant_id' => $t['tenant']['id']]);

        $this->api('post', "platform/tenants/{$t['tenant']['id']}/status", $this->platformToken(), ['status' => 'active'])->assertStatus(200);
        $this->api('get', 'branches', $t['token'])->assertStatus(200);
    }

    public function testBranchLimitIsEnforcedAndCanBeOverridden(): void
    {
        $t = $this->createTenant('Tiny Venue', 'starter'); // max_branches = 1

        $this->assertApiError($this->api('post', 'branches', $t['token'], ['name' => 'Second', 'code' => 'TWO']), 403, 'PLAN_LIMIT_EXCEEDED');

        $this->api('put', "platform/tenants/{$t['tenant']['id']}/limits", $this->platformToken(), ['branches' => 2])->assertStatus(200);
        $this->api('post', 'branches', $t['token'], ['name' => 'Second', 'code' => 'TWO'])->assertStatus(201);
    }

    public function testUserLimitIsEnforced(): void
    {
        $t = $this->createTenant('Tiny Venue', 'starter'); // max_users = 5
        for ($i = 1; $i <= 4; $i++) {
            $this->api('post', 'users', $t['token'], ['name' => "User {$i}", 'email' => "u{$i}@tiny.test", 'password' => 'Password!12345'])->assertStatus(201);
        }
        $this->assertApiError($this->api('post', 'users', $t['token'], ['name' => 'Six', 'email' => 'u6@tiny.test', 'password' => 'Password!12345']), 403, 'PLAN_LIMIT_EXCEEDED');
    }

    public function testPlansAreDataDrivenAndValidateDependencies(): void
    {
        $token = $this->platformToken();

        $created = $this->api('post', 'platform/plans', $token, [
            'code' => 'community', 'name' => 'Community', 'price_monthly' => 0,
            'max_users' => 3, 'max_branches' => 1, 'modules' => ['customers', 'resources'],
        ]);
        $plan = $this->expect($created, 201)['data'];
        $this->assertSame(['customers', 'resources'], $plan['modules']);

        // bookings requires resources AND customers in the same plan
        $this->assertApiError($this->api('put', "platform/plans/{$plan['id']}", $token, ['modules' => ['bookings', 'resources']]), 422);

        $this->api('put', "platform/plans/{$plan['id']}", $token, ['modules' => ['bookings', 'resources', 'customers']])->assertStatus(200);
    }

    public function testPlanInUseIsDeactivatedNotDeleted(): void
    {
        $this->createTenant('Busy Lodge', 'starter');
        $starter = (new SubscriptionPlanModel())->where('code', 'starter')->first();

        $this->assertApiError($this->api('delete', "platform/plans/{$starter['id']}", $this->platformToken()), 409, 'PLAN_IN_USE');
        $this->seeInDatabase('subscription_plans', ['id' => $starter['id'], 'is_active' => 0, 'deleted_at' => null]);
    }

    public function testPlatformSettings(): void
    {
        $this->api('put', 'platform/settings', $this->platformToken(), ['signup_enabled' => false])->assertStatus(200);

        $this->assertApiError($this->api('post', 'auth/register', null, [
            'organisation_name' => 'Nope', 'name' => 'N', 'email' => 'n@n.test', 'password' => 'Password!12345',
        ]), 403, 'SIGNUP_DISABLED');
    }

    public function testCannotDisableCoreModuleGlobally(): void
    {
        $this->assertApiError($this->api('put', 'platform/modules/core', $this->platformToken(), ['status' => 'disabled']), 409, 'MODULE_IS_CORE');
    }

    public function testPlatformAuditLogShowsAllTenants(): void
    {
        $a = $this->createTenant('One');
        $b = $this->createTenant('Two');

        $logs    = $this->json($this->api('get', 'platform/audit-logs?action=tenant.created', $this->platformToken()))['data'];
        $tenants = array_column($logs, 'tenant_id');
        $this->assertContains($a['tenant']['id'], $tenants);
        $this->assertContains($b['tenant']['id'], $tenants);
    }

    public function testPublicProfileOnlyForOperationalTenants(): void
    {
        $t = $this->createTenant('Public Lodge');
        $data = $this->expect($this->api('get', "public/{$t['tenant']['slug']}/profile"), 200)['data'];
        $this->assertSame('Public Lodge', $data['name']);
        $this->assertArrayNotHasKey('tax_number', $data);

        $this->api('post', "platform/tenants/{$t['tenant']['id']}/status", $this->platformToken(), ['status' => 'suspended']);
        $this->assertApiError($this->api('get', "public/{$t['tenant']['slug']}/profile"), 404);
    }
}
