<?php

namespace App\Core\Filters;

use App\Core\Auth\JwtService;
use App\Core\Exceptions\UnauthorizedException;
use App\Models\TenantModel;
use App\Modules\Customers\Models\CustomerModel;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Customer portal session: a short-lived customer token bound to one
 * organisation and, for links handed out by public flows, one record.
 */
final class CustomerAuthFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $token = $this->bearerToken($request) ?? throw new UnauthorizedException('Please open your secure portal link again.');
        $claims = service('jwt')->decode($token);
        if ($claims['typ'] !== JwtService::TYPE_CUSTOMER || empty($claims['tid'])) {
            throw new UnauthorizedException('Invalid portal session.', [], 'TOKEN_INVALID');
        }
        $tenant = (new TenantModel())->find($claims['tid']);
        if ($tenant === null || ! in_array($tenant['status'], TenantModel::OPERATIONAL_STATUSES, true)) {
            throw new UnauthorizedException('This organisation is not available.', [], 'TOKEN_INVALID');
        }
        $customer = (new CustomerModel())->forTenant($tenant['id'])->find($claims['sub']);
        if ($customer === null || $customer['status'] === 'blocked') {
            throw new UnauthorizedException('Invalid portal session.', [], 'TOKEN_INVALID');
        }
        $scope = null;
        if (! empty($claims['scp']) && preg_match('/^(booking|ticket_order|invoice|quotation):([0-9a-f-]{36})$/', (string) $claims['scp'], $m) === 1) {
            $scope = ['type' => $m[1], 'id' => $m[2]];
        } elseif (! empty($claims['scp'])) {
            throw new UnauthorizedException('Invalid portal session.', [], 'TOKEN_INVALID');
        }

        service('tenantContext')->setCustomer($tenant, $customer, $scope);
    }
}
