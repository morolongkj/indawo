<?php

namespace Tests\Support;

use App\Auth\Services\AuthService;
use App\Core\Auth\JwtService;
use App\Database\Seeds\PlatformSeeder;
use App\Models\PlatformAdminModel;
use App\Modules\Users\Models\RoleModel;
use App\Modules\Users\Models\UserBranchModel;
use App\Modules\Users\Models\UserModel;
use App\Modules\Users\Models\UserRoleModel;
use App\Platform\Services\TenantProvisioningService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Indawo;
use Config\Services;
use Tests\Support\Modules\AlphaModule;
use Tests\Support\Modules\BetaModule;
use Tests\Support\Modules\OccupancyModule;
use Tests\Support\Modules\PlannedModule;

/**
 * Base for Indawo tests: fresh in-memory database per test, platform seed
 * (registry + plans), helpers to provision tenants and call the API as a
 * given user.
 */
abstract class TestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null; // run migrations from every module namespace
    protected $seed        = '';

    /** Register the test fixture modules (test_alpha, test_beta). */
    protected bool $withFixtureModules = false;

    protected function setUp(): void
    {
        parent::setUp();

        $config             = config(Indawo::class);
        $config->rateLimits = ['auth' => [0, 60], 'public' => [0, 60], 'api' => [0, 60]];

        if ($this->withFixtureModules) {
            $config->modules = [...$config->modules, AlphaModule::class, BetaModule::class, OccupancyModule::class, PlannedModule::class];
        }
        // Fresh registry, route collection and router for every test.
        foreach (['tenantContext', 'audit', 'jwt', 'tokenService', 'authService', 'sessionService', 'moduleRegistry', 'moduleService', 'permissionService', 'featureService', 'subscriptionService', 'navigationService', 'routes', 'router'] as $service) {
            Services::resetSingle($service);
        }

        $this->seed(PlatformSeeder::class);

        // Enterprise includes every registered non-core module, fixtures included.
        $this->resetKernelCaches();
    }

    protected function tearDown(): void
    {
        service('tenantContext')->reset();
        parent::tearDown();
    }

    protected function resetKernelCaches(): void
    {
        service('moduleService')->forget();
        service('permissionService')->forget();
        service('featureService')->forget();
    }

    /**
     * Provision a tenant with an admin. Returns tenant, admin and an access token.
     *
     * @return array{tenant: array, admin: array, token: string}
     */
    protected function createTenant(string $name, string $planCode = 'enterprise', ?int $trialDays = 0): array
    {
        $provisioning = new TenantProvisioningService(service('subscriptionService'), service('moduleService'), service('tenantContext'), service('audit'));
        $slug         = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name));
        $result       = $provisioning->provision([
            'name'       => $name,
            'plan_code'  => $planCode,
            'trial_days' => $trialDays,
            'admin'      => ['name' => "{$name} Admin", 'email' => "admin@{$slug}.test", 'password' => 'Password!12345'],
        ]);
        $this->resetKernelCaches();

        return [
            'tenant' => $result['tenant'],
            'admin'  => $result['admin'],
            'token'  => $this->tokenFor($result['admin']['id'], $result['tenant']['id']),
        ];
    }

    /**
     * Create a staff user in a tenant with the given system role.
     *
     * @param list<string>|null $branchIds null = all branches
     */
    protected function createUser(array $tenant, string $roleSlug, string $email, ?array $branchIds = null, string $status = 'active'): array
    {
        $user = service('tenantContext')->runAs($tenant, static function () use ($roleSlug, $email, $branchIds, $status) {
            $id = (new UserModel())->create([
                'name'          => ucfirst(strtok($email, '@')),
                'email'         => $email,
                'password_hash' => AuthService::hashPassword('Password!12345'),
                'status'        => $status,
                'all_branches'  => $branchIds === null ? 1 : 0,
            ]);
            $role = (new RoleModel())->where('slug', $roleSlug)->first();
            (new UserRoleModel())->insert(['user_id' => $id, 'role_id' => $role['id']]);
            foreach ($branchIds ?? [] as $branchId) {
                (new UserBranchModel())->insert(['user_id' => $id, 'branch_id' => $branchId]);
            }

            return (new UserModel())->find($id);
        });
        $this->resetKernelCaches();

        return [...$user, 'token' => $this->tokenFor($user['id'], $tenant['id'])];
    }

    protected function tokenFor(string $userId, string $tenantId): string
    {
        return service('jwt')->issue(JwtService::TYPE_USER, $userId, $tenantId)['token'];
    }

    protected function platformToken(): string
    {
        $admin = (new PlatformAdminModel())->where('email', PlatformSeeder::ADMIN_EMAIL)->first();

        return service('jwt')->issue(JwtService::TYPE_PLATFORM, $admin['id'])['token'];
    }

    /** Perform a JSON API call with a bearer token. */
    protected function api(string $method, string $uri, ?string $token = null, array $body = []): TestResponse
    {
        $this->resetKernelCaches();
        service('tenantContext')->reset();

        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $request = $this->withHeaders($headers);
        if ($body !== [] || in_array(strtolower($method), ['post', 'put', 'patch'], true)) {
            $request = $request->withBodyFormat('json');
        }

        $response = $request->call($method, 'api/v1/' . ltrim($uri, '/'), $body);
        service('tenantContext')->reset();

        return $response;
    }

    /** Assert the status and return the decoded body. */
    protected function expect(TestResponse $response, int $status): array
    {
        $response->assertStatus($status);

        return $this->json($response);
    }

    protected function json(TestResponse $response): array
    {
        return json_decode($response->getJSON(), true);
    }

    protected function assertApiError(TestResponse $response, int $status, ?string $code = null): void
    {
        $response->assertStatus($status);
        $body = $this->json($response);
        $this->assertFalse($body['success'], 'Expected an error envelope.');
        if ($code !== null) {
            $this->assertSame($code, $body['code'], 'Unexpected error code: ' . json_encode($body));
        }
    }
}
