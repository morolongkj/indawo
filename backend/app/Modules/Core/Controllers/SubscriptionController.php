<?php

namespace App\Modules\Core\Controllers;

use App\Core\Http\ApiController;
use App\Models\SubscriptionPlanModel;
use CodeIgniter\HTTP\ResponseInterface;

final class SubscriptionController extends ApiController
{
    public function index(): ResponseInterface
    {
        $tenantId = $this->context()->requireTenantId();
        $summary  = service('subscriptionService')->summary($tenantId);

        if ($summary['subscription'] !== null) {
            $summary['subscription']['modules'] = service('subscriptionService')->planModuleKeys($summary['subscription']['plan_id']);
        }

        return $this->ok($summary);
    }

    /** Public plans for the upgrade screen. */
    public function plans(): ResponseInterface
    {
        $plans = (new SubscriptionPlanModel())->where('is_active', 1)->where('is_public', 1)->orderBy('sort_order')->findAll();
        foreach ($plans as &$plan) {
            $plan['modules'] = service('subscriptionService')->planModuleKeys($plan['id']);
        }

        return $this->ok($plans);
    }
}
