<?php

namespace App\Modules\Payments;

use App\Core\Modules\ModuleDefinition;
use App\Core\Support\Money;
use App\Modules\Payments\Models\PaymentModel;
use App\Modules\Payments\Services\Payments;
use CodeIgniter\Router\RouteCollection;

/** Payments, proof-of-payment review, receipts, refunds and pluggable providers. */
final class PaymentsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'payments';
    }

    public function name(): string
    {
        return 'Payments';
    }

    public function description(): string
    {
        return 'Payment recording, proof review, receipts, refunds and pluggable payment gateways.';
    }

    public function dependencies(): array
    {
        return ['finance'];
    }

    public function icon(): string
    {
        return 'bi-credit-card-2-front';
    }

    public function sortOrder(): int
    {
        return 19;
    }

    public function permissions(): array
    {
        return [
            'payment.view' => 'View payments and receipts',
            'payment.record' => 'Record payments',
            'payment.approve' => 'Approve or reject submitted payments',
            'payment.refund' => 'Refund payments',
            'payment.providers.manage' => 'Configure payment methods',
        ];
    }

    public function features(): array
    {
        return [
            'online_payments' => ['name' => 'Online payments', 'description' => 'Customers can pay invoices from the customer portal.', 'default' => true],
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'payments', 'label' => 'Payments', 'icon' => 'bi-credit-card-2-front', 'route' => '/finance/payments', 'permission' => 'payment.view', 'section' => 'Finance', 'order' => 71],
        ];
    }

    public function settingsSections(): array
    {
        return [['key' => 'payments', 'label' => 'Payment methods', 'icon' => 'bi-credit-card', 'route' => '/settings/payments', 'permission' => 'payment.providers.manage', 'order' => 51]];
    }

    public function defaultConfiguration(): array
    {
        return Payments::defaults();
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('payments', ['namespace' => 'App\Modules\Payments\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'PaymentsController::index', ['filter' => 'permission:payment.view']);
            $routes->post('', 'PaymentsController::record', ['filter' => 'permission:payment.record']);
            $routes->get('methods', 'PaymentsController::methods', ['filter' => 'permission:payment.view']);
            $routes->get('settings', 'PaymentsController::settings', ['filter' => 'permission:payment.providers.manage']);
            $routes->put('settings', 'PaymentsController::updateSettings', ['filter' => 'permission:payment.providers.manage']);
            $routes->get('receipts', 'PaymentsController::receipts', ['filter' => 'permission:payment.view']);
            $routes->get('receipts/(:uuid)/pdf', 'PaymentsController::receiptPdf/$1', ['filter' => 'permission:payment.view']);
            $routes->get('refunds', 'PaymentsController::refunds', ['filter' => 'permission:payment.view']);
            $routes->get('(:uuid)', 'PaymentsController::show/$1', ['filter' => 'permission:payment.view']);
            $routes->post('(:uuid)/proof', 'PaymentsController::uploadProof/$1', ['filter' => 'permission:payment.record']);
            $routes->get('(:uuid)/proof', 'PaymentsController::proof/$1', ['filter' => 'permission:payment.view']);
            $routes->post('(:uuid)/approve', 'PaymentsController::approve/$1', ['filter' => 'permission:payment.approve']);
            $routes->post('(:uuid)/reject', 'PaymentsController::reject/$1', ['filter' => 'permission:payment.approve']);
            $routes->post('(:uuid)/refund', 'PaymentsController::refund/$1', ['filter' => 'permission:payment.refund']);
        });
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->post('(:segment)/payments/callback/(:segment)', '\App\Modules\Payments\Controllers\PaymentCallbackController::handle/$1/$2');
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->group('', ['namespace' => 'App\Modules\Payments\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('payment-methods', 'PortalPaymentsController::methods');
            $routes->post('invoices/(:uuid)/pay', 'PortalPaymentsController::pay/$1');
            $routes->post('payments/(:uuid)/proof', 'PortalPaymentsController::uploadProof/$1');
            $routes->get('payments', 'PortalPaymentsController::payments');
            $routes->get('receipts/(:uuid)/pdf', 'PortalPaymentsController::receiptPdf/$1');
        });
    }

    public function dashboardCards(): array
    {
        return [
            [
                'key' => 'payments-review', 'label' => 'Payments to review', 'icon' => 'bi-patch-question', 'permission' => 'payment.approve', 'route' => '/finance/payments',
                'resolve' => static fn (): int => (new PaymentModel())->where('status', 'awaiting_review')->countAllResults(),
            ],
            [
                'key' => 'payments-today', 'label' => 'Received today', 'icon' => 'bi-cash-coin', 'permission' => 'payment.view', 'route' => '/finance/payments',
                'resolve' => static fn (): string => Money::format(array_sum(array_column((new PaymentModel())->select('amount')->whereIn('status', PaymentModel::SETTLED_STATUSES)->where('received_at >=', date('Y-m-d 00:00:00'))->findAll(), 'amount')), service('tenantContext')->tenant()['currency'] ?? 'LSL'),
            ],
        ];
    }
}
