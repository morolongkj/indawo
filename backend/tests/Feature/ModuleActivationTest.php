<?php

namespace Tests\Feature;

use App\Models\ModuleModel;
use App\Models\SubscriptionPlanModel;
use Tests\Support\TestCase;

/**
 * Module system: dependencies, entitlement, route protection, global kill
 * switch and plan reconciliation. Uses fixture modules test_alpha and
 * test_beta (beta depends on alpha).
 *
 * @internal
 */
final class ModuleActivationTest extends TestCase
{
    protected bool $withFixtureModules = true;

    private array $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->createTenant('Module Lodge');
        // Start from a clean slate: fixture modules off.
        $this->api('post', 'modules/test_beta/disable', $this->t['token']);
        $this->api('post', 'modules/test_alpha/disable', $this->t['token']);
    }

    public function testDisabledModuleRoutesAreRejectedByBackend(): void
    {
        $this->assertApiError($this->api('get', 'test-alpha/ping', $this->t['token']), 403, 'MODULE_DISABLED');
    }

    public function testEnabledModuleRoutesWork(): void
    {
        $this->api('post', 'modules/test_alpha/enable', $this->t['token'])->assertStatus(200);

        $response = $this->api('get', 'test-alpha/ping', $this->t['token']);
        $response->assertStatus(200);
        $this->assertSame($this->t['tenant']['id'], $this->json($response)['data']['tenant']);
    }

    public function testEnablingRequiresDependencies(): void
    {
        $this->assertApiError($this->api('post', 'modules/test_beta/enable', $this->t['token']), 409, 'MODULE_DEPENDENCIES_MISSING');
        $this->assertApiError($this->api('get', 'test-beta/ping', $this->t['token']), 403, 'MODULE_DISABLED');
    }

    public function testEnableWithDependenciesEnablesParents(): void
    {
        $body = $this->json($this->api('post', 'modules/test_beta/enable', $this->t['token'], ['with_dependencies' => true]));

        $this->assertSame(['test_alpha', 'test_beta'], $body['data']['enabled']);
        $this->api('get', 'test-beta/ping', $this->t['token'])->assertStatus(200);
    }

    public function testDisablingParentWithActiveDependentIsBlocked(): void
    {
        $this->api('post', 'modules/test_beta/enable', $this->t['token'], ['with_dependencies' => true]);

        $response = $this->api('post', 'modules/test_alpha/disable', $this->t['token']);
        $this->assertApiError($response, 409, 'MODULE_HAS_DEPENDENTS');
        $this->assertSame(['test_beta'], $this->json($response)['errors']['active_dependents']);

        $this->api('get', 'test-beta/ping', $this->t['token'])->assertStatus(200);
    }

    public function testCascadeDisableTurnsOffDependents(): void
    {
        $this->api('post', 'modules/test_beta/enable', $this->t['token'], ['with_dependencies' => true]);
        $body = $this->json($this->api('post', 'modules/test_alpha/disable', $this->t['token'], ['cascade' => true]));

        $this->assertSame(['test_beta', 'test_alpha'], $body['data']['disabled']);
        $this->assertApiError($this->api('get', 'test-beta/ping', $this->t['token']), 403, 'MODULE_DISABLED');
    }

    public function testCoreModulesCannotBeDisabled(): void
    {
        $this->assertApiError($this->api('post', 'modules/branches/disable', $this->t['token']), 409, 'MODULE_IS_CORE');
    }

    public function testPlannedModulesCannotBeEnabled(): void
    {
        $this->assertApiError($this->api('post', 'modules/test_planned/enable', $this->t['token'], ['with_dependencies' => true]), 409, 'MODULE_UNAVAILABLE');
    }

    public function testModulesOutsidePlanCannotBeEnabled(): void
    {
        $starter = $this->createTenant('Small Hall', 'starter');
        $this->assertApiError($this->api('post', 'modules/test_alpha/enable', $starter['token']), 409, 'MODULE_NOT_IN_PLAN');
    }

    public function testGloballyDisabledModuleStopsWorkingForEveryTenant(): void
    {
        $this->api('post', 'modules/test_alpha/enable', $this->t['token'])->assertStatus(200);
        (new ModuleModel())->update('test_alpha', ['status' => ModuleModel::STATUS_DISABLED]);

        $this->assertApiError($this->api('get', 'test-alpha/ping', $this->t['token']), 403, 'MODULE_DISABLED');
    }

    public function testDisabledModulePermissionsAndNavigationDisappear(): void
    {
        $me = $this->json($this->api('get', 'auth/me', $this->t['token']))['data'];
        $this->assertNotContains('alpha.view', $me['permissions']);
        $this->assertNotContains('alpha', array_column($me['navigation'], 'key'));
        $this->assertNotContains('test_alpha', $me['modules']);

        $this->api('post', 'modules/test_alpha/enable', $this->t['token']);

        $me = $this->json($this->api('get', 'auth/me', $this->t['token']))['data'];
        $this->assertContains('alpha.view', $me['permissions']);
        $this->assertContains('alpha', array_column($me['navigation'], 'key'));
    }

    public function testFeatureFlagsFollowModuleState(): void
    {
        $this->api('post', 'modules/test_alpha/enable', $this->t['token']);
        $this->api('put', 'features/alpha_feature', $this->t['token'], ['enabled' => true])->assertStatus(200);
        $this->assertContains('alpha_feature', $this->json($this->api('get', 'auth/me', $this->t['token']))['data']['features']);

        $this->api('post', 'modules/test_alpha/disable', $this->t['token'])->assertStatus(200);
        $this->assertNotContains('alpha_feature', $this->json($this->api('get', 'auth/me', $this->t['token']))['data']['features']);
    }

    public function testPlanDowngradeDisablesModulesNoLongerIncluded(): void
    {
        $this->api('post', 'modules/test_alpha/enable', $this->t['token']);
        $starter = (new SubscriptionPlanModel())->where('code', 'starter')->first();

        $body = $this->json($this->api('post', "platform/tenants/{$this->t['tenant']['id']}/subscription", $this->platformToken(), ['plan_id' => $starter['id']]));

        $this->assertContains('test_alpha', $body['data']['modules_disabled']);
        $this->assertApiError($this->api('get', 'test-alpha/ping', $this->t['token']), 403, 'MODULE_DISABLED');
    }

    public function testSuperAdminCanGrantModuleOutsidePlan(): void
    {
        $starter = $this->createTenant('Override Hall', 'starter');
        $this->api('post', "platform/tenants/{$starter['tenant']['id']}/modules/test_alpha/enable", $this->platformToken(), ['outside_plan' => true])->assertStatus(200);

        $this->api('get', 'test-alpha/ping', $starter['token'])->assertStatus(200);
    }

    public function testModuleActivationIsAudited(): void
    {
        $this->api('post', 'modules/test_alpha/enable', $this->t['token']);
        $logs = $this->json($this->api('get', 'audit-logs?action=module.enabled', $this->t['token']))['data'];

        $this->assertSame('test_alpha', $logs[0]['entity_id']);
        $this->assertSame($this->t['admin']['id'], $logs[0]['user_id']);
    }
}
