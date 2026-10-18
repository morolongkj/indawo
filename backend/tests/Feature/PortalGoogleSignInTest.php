<?php

namespace Tests\Feature;

use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Portal\Services\GoogleIdTokenVerifier;
use Config\Services;
use Firebase\JWT\JWT;
use Tests\Support\TestCase;

final class PortalGoogleSignInTest extends TestCase
{
    private const CLIENT_ID = 'test-client.apps.googleusercontent.com';

    private static string $privateKey;
    private static array $jwks;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $details = openssl_pkey_get_details($key)['rsa'];
        self::$privateKey = $pem;
        self::$jwks = ['keys' => [[
            'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-key',
            'n' => JWT::urlsafeB64Encode($details['n']), 'e' => JWT::urlsafeB64Encode($details['e']),
        ]]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $jwks = self::$jwks;
        Services::injectMock('googleTokenVerifier', new class (self::CLIENT_ID, $jwks) extends GoogleIdTokenVerifier {
            public function __construct(string $clientId, private readonly array $jwks) { parent::__construct($clientId); }
            protected function keys(): array { return $this->jwks; }
        });
    }

    public function testExistingCustomerSignsInWithFullAccess(): void
    {
        $tenant = $this->createTenant('Google Lodge');
        $slug = $tenant['tenant']['slug'];
        $customer = $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'individual', 'name' => 'Palesa Mohapi', 'email' => 'palesa@example.test']), 201)['data'];

        $this->assertSame(self::CLIENT_ID, $this->expect($this->api('get', "public/{$slug}/portal/options"), 200)['data']['google_client_id']);

        $session = $this->expect($this->api('post', "public/{$slug}/portal/google", null, ['credential' => $this->token(['email' => 'Palesa@Example.test'])]), 200)['data'];
        $this->assertFalse($session['created']);
        $this->assertNull($session['scope']);
        $me = $this->expect($this->api('get', 'portal/me', $session['access_token']), 200)['data'];
        $this->assertSame($customer['id'], $me['customer']['id']);
    }

    public function testNewGoogleUserIsSignedUpAsACustomer(): void
    {
        $tenant = $this->createTenant('Google Signup');
        $session = $this->expect($this->api('post', "public/{$tenant['tenant']['slug']}/portal/google", null, ['credential' => $this->token(['email' => 'new@example.test', 'name' => 'Lerato Nkosi'])]), 200)['data'];
        $this->assertTrue($session['created']);

        $created = (new CustomerModel())->forTenant($tenant['tenant']['id'])->where('email', 'new@example.test')->first();
        $this->assertSame('Lerato Nkosi', $created['name']);
        $this->assertSame('portal', $created['source']);
        $this->expect($this->api('get', 'portal/me', $session['access_token']), 200);
    }

    public function testInvalidTokensAreRejected(): void
    {
        $tenant = $this->createTenant('Google Reject');
        $slug = $tenant['tenant']['slug'];
        $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'individual', 'name' => 'Blocked', 'email' => 'blocked@example.test', 'status' => 'blocked']), 201);

        $cases = [
            'GOOGLE_TOKEN_INVALID' => [$this->token(['aud' => 'someone-else.apps.googleusercontent.com']), $this->token(['iss' => 'https://evil.example']), $this->token(['exp' => time() - 3600]), $this->token([], true)],
            'GOOGLE_EMAIL_UNVERIFIED' => [$this->token(['email_verified' => false])],
            'CUSTOMER_BLOCKED' => [$this->token(['email' => 'blocked@example.test'])],
        ];
        foreach ($cases as $code => $tokens) {
            foreach ($tokens as $token) {
                $this->assertApiError($this->api('post', "public/{$slug}/portal/google", null, ['credential' => $token]), 401, $code);
            }
        }
        $this->assertSame(0, (new CustomerModel())->forTenant($tenant['tenant']['id'])->where('email', 'intruder@example.test')->countAllResults());
    }

    public function testOrganisationCanTurnGoogleSignInOff(): void
    {
        $tenant = $this->createTenant('Google Off');
        $slug = $tenant['tenant']['slug'];
        service('featureService')->set($tenant['tenant']['id'], 'customer_google_sign_in', false);

        $this->assertNull($this->expect($this->api('get', "public/{$slug}/portal/options"), 200)['data']['google_client_id']);
        $this->assertApiError($this->api('post', "public/{$slug}/portal/google", null, ['credential' => $this->token()]), 401, 'GOOGLE_SIGNIN_DISABLED');
    }

    private function token(array $overrides = [], bool $forged = false): string
    {
        $claims = [
            'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT_ID, 'sub' => '1234567890',
            'email' => 'intruder@example.test', 'email_verified' => true, 'name' => 'Google User',
            'iat' => time(), 'exp' => time() + 600, ...$overrides,
        ];
        $key = self::$privateKey;
        if ($forged) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $key);
        }

        return JWT::encode($claims, $key, 'RS256', 'test-key');
    }
}
