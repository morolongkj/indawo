<?php

namespace App\Core\Auth;

use App\Core\Exceptions\UnauthorizedException;
use App\Core\Support\Uuid;
use Config\Indawo;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use Throwable;

/**
 * Short-lived HS256 access tokens. Tokens identify the subject only; roles
 * and permissions are resolved per request so revocations apply instantly.
 */
final class JwtService
{
    public const TYPE_USER     = 'user';
    public const TYPE_PLATFORM = 'platform';
    public const TYPE_CUSTOMER = 'customer';

    public function __construct(private readonly Indawo $config)
    {
    }

    /**
     * @return array{token:string, expires_in:int}
     */
    public function issue(string $type, string $subjectId, ?string $tenantId = null, array $extraClaims = [], ?int $ttl = null): array
    {
        $now = time();
        $ttl ??= $this->config->accessTokenTtl;

        $claims = [
            'iss' => $this->config->jwtIssuer,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttl,
            'jti' => Uuid::v7(),
            'sub' => $subjectId,
            'typ' => $type,
        ];
        if ($tenantId !== null) {
            $claims['tid'] = $tenantId;
        }
        $claims += array_diff_key($extraClaims, array_flip(['iss', 'iat', 'nbf', 'exp', 'jti', 'sub', 'typ', 'tid']));

        return ['token' => JWT::encode($claims, $this->secret(), 'HS256'), 'expires_in' => $ttl];
    }

    /**
     * @return array{sub:string, typ:string, tid?:string, exp:int}
     */
    public function decode(string $token): array
    {
        try {
            JWT::$leeway = 10;
            $claims = (array) JWT::decode($token, new Key($this->secret(), 'HS256'));
        } catch (ExpiredException) {
            throw new UnauthorizedException('Access token expired.', [], 'TOKEN_EXPIRED');
        } catch (Throwable) {
            throw new UnauthorizedException('Invalid access token.', [], 'TOKEN_INVALID');
        }

        if (($claims['iss'] ?? null) !== $this->config->jwtIssuer || empty($claims['sub']) || empty($claims['typ'])) {
            throw new UnauthorizedException('Invalid access token.', [], 'TOKEN_INVALID');
        }

        return $claims;
    }

    private function secret(): string
    {
        $secret = $this->config->jwtSecret;
        if (strlen($secret) < 32) {
            throw new RuntimeException('JWT secret is missing or too short. Set indawo.jwtSecret (>= 32 chars) in .env.');
        }

        return $secret;
    }
}
