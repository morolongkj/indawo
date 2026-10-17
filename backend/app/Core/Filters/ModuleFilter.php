<?php

namespace App\Core\Filters;

use CodeIgniter\HTTP\RequestInterface;

/**
 * RequireTenantModule: rejects the request unless every module named in the
 * filter arguments is enabled for the current tenant.
 *
 *   'filter' => 'module:ticketing'
 */
final class ModuleFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $tenantId = service('tenantContext')->tenantId();
        foreach ($arguments ?? [] as $moduleKey) {
            service('moduleService')->requireEnabled($tenantId, $moduleKey);
        }
    }
}
