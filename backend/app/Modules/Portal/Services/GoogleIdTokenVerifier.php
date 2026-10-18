<?php

namespace App\Modules\Portal\Services;

use App\Core\Exceptions\UnauthorizedException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

/**
 * Verifies a Google Identity Services ID token ("credential"): RS256
 * signature against Google's published keys, issuer, audience (our OAuth
 * client ID), expiry and a verified email address.
 */
class GoogleIdTokenVerifier
{
    public const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];
    private const CACHE_KEY = 'indawo_google_jwks';

    public function __construct(private readonly string $clientId)
    {
    }

    public function enabled(): bool
    {
        return $this->clientId !== '';
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    /**
     * @return array{sub: string, email: string, name: string}
     */
    public function verify(string $credential): array
    {
        if (! $this->enabled()) {
            throw new UnauthorizedException('Google sign-in is not configured.', [], 'GOOGLE_SIGNIN_DISABLED');
        }
        $leeway = JWT::$leeway;
        JWT::$leeway = 60; // tolerate small clock skew with Google
        try {
            $claims = (array) JWT::decode($credential, JWK::parseKeySet($this->keys(), 'RS256'));
        } catch (\Throwable) {
            throw new UnauthorizedException('Google sign-in could not be verified. Please try again.', [], 'GOOGLE_TOKEN_INVALID');
        } finally {
            JWT::$leeway = $leeway;
        }
        $audience = (array) ($claims['aud'] ?? []);
        if (! in_array($claims['iss'] ?? '', self::ISSUERS, true) || ! in_array($this->clientId, $audience, true)) {
            throw new UnauthorizedException('Google sign-in could not be verified. Please try again.', [], 'GOOGLE_TOKEN_INVALID');
        }
        $email = strtolower(trim((string) ($claims['email'] ?? '')));
        $verified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOL);
        if ($email === '' || ! $verified || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new UnauthorizedException('Your Google account email is not verified.', [], 'GOOGLE_EMAIL_UNVERIFIED');
        }

        return [
            'sub' => (string) ($claims['sub'] ?? ''),
            'email' => $email,
            'name' => trim((string) ($claims['name'] ?? '')) ?: strstr($email, '@', true),
        ];
    }

    /** Google's signing keys, cached for as long as Google allows (max-age). */
    protected function keys(): array
    {
        $cached = cache(self::CACHE_KEY);
        if (is_array($cached) && isset($cached['keys'])) {
            return $cached;
        }
        $curl = curl_init(self::JWKS_URL);
        $maxAge = 3600;
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$maxAge): int {
                if (preg_match('/^cache-control:.*max-age=(\d+)/i', $header, $m)) {
                    $maxAge = (int) $m[1];
                }

                return strlen($header);
            },
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $jwks = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || ! is_array($jwks) || empty($jwks['keys'])) {
            throw new \RuntimeException('Could not load Google signing keys.');
        }
        cache()->save(self::CACHE_KEY, $jwks, max(300, min($maxAge, 86400)));

        return $jwks;
    }
}
