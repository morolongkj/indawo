<?php

namespace App\Core\Filters;

use App\Core\Auth\JwtService;
use App\Core\Exceptions\UnauthorizedException;
use App\Models\PlatformAdminModel;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Authenticates a SaaS super administrator. Tenant tokens are rejected.
 */
final class PlatformAuthFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $token  = $this->bearerToken($request) ?? throw new UnauthorizedException('Authentication required.');
        $claims = service('jwt')->decode($token);

        if ($claims['typ'] !== JwtService::TYPE_PLATFORM) {
            throw new UnauthorizedException('Platform administrator access required.', [], 'TOKEN_INVALID');
        }

        $admin = (new PlatformAdminModel())->find($claims['sub']);
        if ($admin === null || ! (int) $admin['is_active']) {
            throw new UnauthorizedException('Your account is not active.', [], 'ACCOUNT_DISABLED');
        }

        service('tenantContext')->setPlatformAdmin($admin);
    }
}
