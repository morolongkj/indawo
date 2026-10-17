<?php

namespace App\Platform\Controllers;

use App\Core\Http\ApiController;
use App\Platform\Services\PlanService;
use App\Platform\Services\PlatformTenantService;
use App\Platform\Services\TenantProvisioningService;

/**
 * Base for super-admin controllers (routes are behind the "platform" filter).
 */
abstract class PlatformController extends ApiController
{
    protected function tenants(): PlatformTenantService
    {
        return new PlatformTenantService(service('subscriptionService'), service('moduleService'), $this->context(), service('audit'));
    }

    protected function provisioning(): TenantProvisioningService
    {
        return new TenantProvisioningService(service('subscriptionService'), service('moduleService'), $this->context(), service('audit'));
    }

    protected function plans(): PlanService
    {
        return new PlanService(service('moduleRegistry'), service('audit'));
    }
}
