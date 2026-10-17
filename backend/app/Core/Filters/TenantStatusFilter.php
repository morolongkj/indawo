<?php

namespace App\Core\Filters;

use App\Core\Exceptions\ApiException;
use App\Core\Exceptions\TenantInactiveException;
use App\Core\Exceptions\UnauthorizedException;
use App\Models\TenantModel;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Gates tenant API access on the organisation's subscription status.
 *   trial (not expired), active, past_due -> allowed
 *   trial expired                         -> 402 TRIAL_EXPIRED
 *   suspended, cancelled                  -> 403 TENANT_INACTIVE
 */
final class TenantStatusFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $tenant = service('tenantContext')->tenant() ?? throw new UnauthorizedException('No tenant context.');

        if (! in_array($tenant['status'], TenantModel::OPERATIONAL_STATUSES, true)) {
            throw new TenantInactiveException('This organisation is ' . $tenant['status'] . '. Please contact support.', [
                'status' => $tenant['status'],
            ]);
        }

        if ($tenant['status'] === 'trial' && $tenant['trial_ends_at'] !== null && strtotime($tenant['trial_ends_at']) < time()) {
            throw new ApiException('Your free trial has ended. Choose a plan to continue.', ['status' => 'trial_expired'], 'TRIAL_EXPIRED', 402);
        }
    }
}
