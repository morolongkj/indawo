<?php

namespace Tests\Feature;

use App\Models\TenantModel;
use App\Modules\Users\Models\UserModel;
use Tests\Support\TestCase;

/**
 * @internal
 */
final class AuthTest extends TestCase
{
    private array $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->createTenant('Auth Lodge');
    }

    private function login(string $email = 'admin@auth-lodge.test', string $password = 'Password!12345', ?string $org = null): \CodeIgniter\Test\TestResponse
    {
        return $this->api('post', 'auth/login', null, array_filter(['email' => $email, 'password' => $password, 'organisation' => $org]));
    }

    public function testLoginReturnsTokenPair(): void
    {
        $data = $this->expect($this->login(), 200)['data'];

        $this->assertNotEmpty($data['access_token']);
        $this->assertStringContainsString('.', $data['refresh_token']);
        $this->assertSame('Bearer', $data['token_type']);
    }

    public function testWrongPasswordAndUnknownEmailGiveSameGenericError(): void
    {
        $wrong   = $this->json($this->login(password: 'nope-nope-nope'));
        $unknown = $this->json($this->login(email: 'ghost@nowhere.test'));

        $this->assertSame('INVALID_CREDENTIALS', $wrong['code']);
        $this->assertSame($wrong['message'], $unknown['message']);
    }

    public function testFailedLoginIsAudited(): void
    {
        $this->login(password: 'nope-nope-nope');
        $this->seeInDatabase('audit_logs', ['action' => 'auth.login_failed', 'tenant_id' => $this->t['tenant']['id']]);
    }

    public function testDisabledUserCannotLoginOrUseExistingToken(): void
    {
        $user = $this->createUser($this->t['tenant'], 'staff', 'off@auth-lodge.test', null, 'disabled');

        $this->assertApiError($this->login('off@auth-lodge.test'), 401, 'ACCOUNT_DISABLED');
        $this->assertApiError($this->api('get', 'auth/me', $user['token']), 401, 'ACCOUNT_DISABLED');
    }

    public function testSuspendedTenantIsBlocked(): void
    {
        (new TenantModel())->update($this->t['tenant']['id'], ['status' => 'suspended']);

        $this->assertApiError($this->login(), 403, 'TENANT_INACTIVE');
        $this->assertApiError($this->api('get', 'branches', $this->t['token']), 403, 'TENANT_INACTIVE');
    }

    public function testExpiredTrialBlocksModulesButNotProfile(): void
    {
        (new TenantModel())->update($this->t['tenant']['id'], ['status' => 'trial', 'trial_ends_at' => date('Y-m-d H:i:s', strtotime('-1 day'))]);

        $this->assertApiError($this->api('get', 'branches', $this->t['token']), 402, 'TRIAL_EXPIRED');
        $this->api('get', 'auth/me', $this->t['token'])->assertStatus(200);
    }

    public function testRefreshRotatesToken(): void
    {
        $first  = $this->json($this->login())['data'];
        $second = $this->expect($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]), 200)['data'];

        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->api('get', 'auth/me', $second['access_token'])->assertStatus(200);
    }

    public function testReusingRotatedRefreshTokenRevokesTheWholeFamily(): void
    {
        $first  = $this->json($this->login())['data'];
        $second = $this->json($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]))['data'];
        $this->ageRotation($first['refresh_token'], 120);

        // Attacker replays the old token long after it was rotated
        $this->assertApiError($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]), 401, 'REFRESH_TOKEN_REUSED');
        // Legitimate newer token is now dead too
        $this->assertApiError($this->api('post', 'auth/refresh', null, ['refresh_token' => $second['refresh_token']]), 401, 'REFRESH_TOKEN_REUSED');
    }

    public function testReusingJustRotatedTokenKeepsTheSessionAlive(): void
    {
        // Two tabs refresh with the same token moments apart (or a response was lost).
        $first  = $this->json($this->login())['data'];
        $second = $this->expect($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]), 200)['data'];
        $third  = $this->expect($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]), 200)['data'];

        $this->api('get', 'auth/me', $third['access_token'])->assertStatus(200);
        $this->expect($this->api('post', 'auth/refresh', null, ['refresh_token' => $second['refresh_token']]), 200);
        $this->expect($this->api('post', 'auth/refresh', null, ['refresh_token' => $third['refresh_token']]), 200);
    }

    public function testGraceWindowDoesNotReviveALoggedOutSession(): void
    {
        $first  = $this->json($this->login())['data'];
        $second = $this->json($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]))['data'];
        $this->api('post', 'auth/logout', $second['access_token'], ['refresh_token' => $second['refresh_token']])->assertStatus(200);

        $this->assertApiError($this->api('post', 'auth/refresh', null, ['refresh_token' => $first['refresh_token']]), 401);
    }

    private function ageRotation(string $refreshToken, int $seconds): void
    {
        db_connect()->table('refresh_tokens')->where('id', explode('.', $refreshToken)[0])
            ->update(['revoked_at' => date('Y-m-d H:i:s', time() - $seconds)]);
    }

    public function testLogoutRevokesRefreshToken(): void
    {
        $tokens = $this->json($this->login())['data'];
        $this->api('post', 'auth/logout', $tokens['access_token'], ['refresh_token' => $tokens['refresh_token']])->assertStatus(200);

        $this->assertApiError($this->api('post', 'auth/refresh', null, ['refresh_token' => $tokens['refresh_token']]), 401);
    }

    public function testInvalidOrMissingTokenIsRejected(): void
    {
        $this->assertApiError($this->api('get', 'branches'), 401, 'UNAUTHENTICATED');
        $this->assertApiError($this->api('get', 'branches', 'not-a-jwt'), 401, 'TOKEN_INVALID');
        $this->assertApiError($this->api('get', 'branches', $this->t['token'] . 'x'), 401, 'TOKEN_INVALID');
    }

    public function testPlatformTokenCannotAccessTenantApiAndViceVersa(): void
    {
        $this->assertApiError($this->api('get', 'branches', $this->platformToken()), 401);
        $this->assertApiError($this->api('get', 'platform/tenants', $this->t['token']), 401);
    }

    public function testOrganisationRequiredWhenEmailExistsInTwoTenants(): void
    {
        $other = $this->createTenant('Other Place');
        $this->createUser($other['tenant'], 'staff', 'admin@auth-lodge.test');

        $this->assertApiError($this->login(), 422, 'ORGANISATION_REQUIRED');
        $this->login(org: $this->t['tenant']['slug'])->assertStatus(200);
    }

    public function testChangePasswordRevokesSessions(): void
    {
        $tokens = $this->json($this->login())['data'];
        $this->api('post', 'auth/change-password', $tokens['access_token'], [
            'current_password' => 'Password!12345',
            'new_password'     => 'BrandNew!Pass2026',
        ])->assertStatus(200);

        $this->assertApiError($this->api('post', 'auth/refresh', null, ['refresh_token' => $tokens['refresh_token']]), 401);
        $this->login(password: 'BrandNew!Pass2026')->assertStatus(200);
    }

    public function testPasswordsAreHashed(): void
    {
        $user = service('tenantContext')->runAs($this->t['tenant'], fn () => (new UserModel())->find($this->t['admin']['id']));
        $this->assertNotSame('Password!12345', $user['password_hash']);
        $this->assertTrue(password_verify('Password!12345', $user['password_hash']));
        $this->assertArrayNotHasKey('password_hash', $this->json($this->api('get', 'auth/me', $this->t['token']))['data']['user']);
    }

    public function testSelfServiceSignupStartsTrial(): void
    {
        $response = $this->api('post', 'auth/register', null, [
            'organisation_name' => 'Roma Conference Centre',
            'name'              => 'Thato M',
            'email'             => 'thato@roma.test',
            'password'          => 'Password!12345',
        ]);
        $response->assertStatus(201);

        $me = $this->json($this->api('get', 'auth/me', $this->json($response)['data']['access_token']))['data'];
        $this->assertSame('trial', $me['organisation']['status']);
        $this->assertSame('starter', $me['subscription']['plan_code']);
        $this->assertSame('roma-conference-centre', $me['organisation']['slug']);
    }

    public function testLoginIsRateLimited(): void
    {
        config(\Config\Indawo::class)->rateLimits['auth'] = [3, 60];
        cache()->clean();

        for ($i = 0; $i < 3; $i++) {
            $this->login(password: 'wrong-wrong-wrong');
        }
        $this->assertApiError($this->login(), 429, 'TOO_MANY_REQUESTS');
    }
}
