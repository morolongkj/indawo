<?php

namespace App\Modules\Payments\Services;

use App\Core\Support\DocumentNumberService;
use App\Modules\Finance\Services\FinanceIntegration;
use App\Modules\Payments\Providers\PaymentProviderRegistry;

/** Factory for PaymentService inside the current tenant context. */
final class Payments
{
    public static function service(): PaymentService
    {
        $context = service('tenantContext');
        $config = service('moduleService')->configuration($context->requireTenantId(), 'payments');

        return new PaymentService($context, service('audit'), new DocumentNumberService($context), FinanceIntegration::invoices(), new PaymentProviderRegistry($config));
    }

    public static function defaults(): array
    {
        return [
            'enabled_providers' => ['cash', 'bank_transfer', 'manual'],
            'customer_providers' => ['bank_transfer'],
            'bank_details' => ['bank_name' => '', 'account_name' => '', 'account_number' => '', 'branch_code' => '', 'swift_code' => ''],
            'max_proof_kb' => 5120,
        ];
    }
}
