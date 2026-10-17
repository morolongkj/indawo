<?php

namespace App\Modules\Marketplace\Services;

use Config\Indawo;

/**
 * Signed marketplace referral. Discovery results carry a short-lived token
 * bound to the tenant; a public booking presenting a valid token is
 * recorded with source "marketplace". The source can therefore not be
 * forged by a client (it drives commission).
 */
final class MarketplaceReferral
{
    private const TTL = 7 * 86400;

    public static function issue(string $tenantId): string
    {
        $expires = time() + self::TTL;

        return $expires . '.' . self::sign($tenantId, $expires);
    }

    public static function isValid(string $tenantId, mixed $token): bool
    {
        if (! is_string($token) || ! preg_match('/^(\d{10})\.([a-f0-9]{32})$/', $token, $m)) {
            return false;
        }

        return (int) $m[1] >= time() && hash_equals(self::sign($tenantId, (int) $m[1]), $m[2]);
    }

    private static function sign(string $tenantId, int $expires): string
    {
        return substr(hash_hmac('sha256', $tenantId . '|' . $expires, config(Indawo::class)->signingKey('marketplace-referral')), 0, 32);
    }
}
