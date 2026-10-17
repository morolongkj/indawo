<?php

namespace App\Core\Filters;

use App\Core\Auth\JwtService;
use App\Core\Exceptions\UnauthorizedException;
use App\Models\TenantModel;
use App\Modules\Users\Models\UserBranchModel;
use App\Modules\Users\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Authenticates a tenant user from the Bearer token and populates
 * TenantContext (tenant, user, accessible branches).
 */
final class AuthFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $token = $this->bearerToken($request) ?? throw new UnauthorizedException('Authentication required.');
        $claims = service('jwt')->decode($token);

        if ($claims['typ'] !== JwtService::TYPE_USER || empty($claims['tid'])) {
            throw new UnauthorizedException('Invalid access token.', [], 'TOKEN_INVALID');
        }

        $tenant = (new TenantModel())->find($claims['tid']) ?? throw new UnauthorizedException('Invalid access token.', [], 'TOKEN_INVALID');
        $user   = (new UserModel())->forTenant($tenant['id'])->find($claims['sub']);

        if ($user === null || $user['status'] !== 'active') {
            throw new UnauthorizedException('Your account is not active.', [], 'ACCOUNT_DISABLED');
        }

        $branchIds = (int) $user['all_branches'] === 1
            ? null
            : (new UserBranchModel())->forTenant($tenant['id'])->branchIdsFor($user['id']);

        service('tenantContext')->setTenantUser($tenant, $user, $branchIds);
    }
}
