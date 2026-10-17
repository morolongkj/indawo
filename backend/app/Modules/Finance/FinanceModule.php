<?php

namespace App\Modules\Finance;

use App\Core\Modules\ModuleDefinition;
use App\Core\Support\Money;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Models\QuotationModel;
use App\Modules\Finance\Services\FinanceSettings;
use CodeIgniter\Router\RouteCollection;

/** Operational finance: quotations, invoices, deposits and credit notes. */
final class FinanceModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'finance';
    }

    public function name(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Quotations, invoices, deposits, credit notes and receivables.';
    }

    public function dependencies(): array
    {
        return ['customers'];
    }

    public function icon(): string
    {
        return 'bi-receipt';
    }

    public function sortOrder(): int
    {
        return 18;
    }

    public function permissions(): array
    {
        return [
            'finance.view' => 'View financial records',
            'finance.quotation.manage' => 'Create and send quotations',
            'finance.invoice.create' => 'Create invoices',
            'finance.invoice.manage' => 'Issue, cancel and adjust invoices',
            'finance.refund' => 'Issue refunds and credit notes',
            'finance.settings.manage' => 'Manage finance settings',
        ];
    }

    public function features(): array
    {
        return [
            'automatic_invoices' => ['name' => 'Automatic invoices', 'description' => 'Create invoices automatically when bookings are confirmed.', 'default' => false],
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'finance', 'label' => 'Finance', 'icon' => 'bi-receipt', 'route' => '/finance', 'permission' => 'finance.view', 'section' => 'Finance', 'order' => 70],
        ];
    }

    public function settingsSections(): array
    {
        return [['key' => 'finance', 'label' => 'Finance & deposits', 'icon' => 'bi-receipt', 'route' => '/settings/finance', 'permission' => 'finance.settings.manage', 'order' => 50]];
    }

    public function defaultConfiguration(): array
    {
        return FinanceSettings::defaults();
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('finance', ['namespace' => 'App\Modules\Finance\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('summary', 'FinanceSummaryController::index', ['filter' => 'permission:finance.view']);
            $routes->get('settings', 'FinanceSettingsController::show', ['filter' => 'permission:finance.settings.manage']);
            $routes->put('settings', 'FinanceSettingsController::update', ['filter' => 'permission:finance.settings.manage']);

            $routes->get('quotations', 'QuotationsController::index', ['filter' => 'permission:finance.view']);
            $routes->post('quotations', 'QuotationsController::create', ['filter' => 'permission:finance.quotation.manage']);
            $routes->get('quotations/(:uuid)', 'QuotationsController::show/$1', ['filter' => 'permission:finance.view']);
            $routes->put('quotations/(:uuid)', 'QuotationsController::update/$1', ['filter' => 'permission:finance.quotation.manage']);
            $routes->get('quotations/(:uuid)/pdf', 'QuotationsController::pdf/$1', ['filter' => 'permission:finance.view']);
            foreach (['send', 'revise', 'accept', 'reject', 'cancel'] as $action) {
                $routes->post("quotations/(:uuid)/{$action}", "QuotationsController::{$action}/\$1", ['filter' => 'permission:finance.quotation.manage']);
            }
            $routes->post('quotations/(:uuid)/convert-to-invoice', 'QuotationsController::convertToInvoice/$1', ['filter' => 'permission:finance.invoice.create']);
            $routes->post('quotations/(:uuid)/convert-to-booking', 'QuotationsController::convertToBooking/$1', ['filter' => 'permission:finance.quotation.manage']);

            $routes->get('invoices', 'InvoicesController::index', ['filter' => 'permission:finance.view']);
            $routes->post('invoices', 'InvoicesController::create', ['filter' => 'permission:finance.invoice.create']);
            $routes->post('invoices/from-booking/(:uuid)', 'InvoicesController::fromBooking/$1', ['filter' => 'permission:finance.invoice.create']);
            $routes->get('invoices/(:uuid)', 'InvoicesController::show/$1', ['filter' => 'permission:finance.view']);
            $routes->put('invoices/(:uuid)', 'InvoicesController::update/$1', ['filter' => 'permission:finance.invoice.create']);
            $routes->get('invoices/(:uuid)/pdf', 'InvoicesController::pdf/$1', ['filter' => 'permission:finance.view']);
            $routes->post('invoices/(:uuid)/issue', 'InvoicesController::issue/$1', ['filter' => 'permission:finance.invoice.manage']);
            $routes->post('invoices/(:uuid)/cancel', 'InvoicesController::cancel/$1', ['filter' => 'permission:finance.invoice.manage']);
            $routes->post('invoices/(:uuid)/credit-notes', 'InvoicesController::creditNote/$1', ['filter' => 'permission:finance.refund']);

            $routes->get('credit-notes', 'CreditNotesController::index', ['filter' => 'permission:finance.view']);
            $routes->get('credit-notes/(:uuid)/pdf', 'CreditNotesController::pdf/$1', ['filter' => 'permission:finance.view']);
        });
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->group('', ['namespace' => 'App\Modules\Finance\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('quotations', 'PortalFinanceController::quotations');
            $routes->get('quotations/(:uuid)', 'PortalFinanceController::quotation/$1');
            $routes->get('quotations/(:uuid)/pdf', 'PortalFinanceController::quotationPdf/$1');
            $routes->post('quotations/(:uuid)/accept', 'PortalFinanceController::accept/$1');
            $routes->post('quotations/(:uuid)/reject', 'PortalFinanceController::reject/$1');
            $routes->get('invoices', 'PortalFinanceController::invoices');
            $routes->get('invoices/(:uuid)', 'PortalFinanceController::invoice/$1');
            $routes->get('invoices/(:uuid)/pdf', 'PortalFinanceController::invoicePdf/$1');
        });
    }

    public function dashboardCards(): array
    {
        return [
            [
                'key' => 'finance-outstanding', 'label' => 'Outstanding balances', 'icon' => 'bi-hourglass-split', 'permission' => 'finance.view', 'route' => '/finance',
                'resolve' => static fn (): string => Money::format(array_sum(array_column((new InvoiceModel())->select('balance_due')->whereIn('status', InvoiceModel::RECEIVABLE_STATUSES)->findAll(), 'balance_due')), service('tenantContext')->tenant()['currency'] ?? 'LSL'),
            ],
            [
                'key' => 'finance-open-quotations', 'label' => 'Open quotations', 'icon' => 'bi-file-earmark-text', 'permission' => 'finance.view', 'route' => '/finance/quotations',
                'resolve' => static fn (): int => (new QuotationModel())->whereIn('status', QuotationModel::OPEN_STATUSES)->countAllResults(),
            ],
        ];
    }

    public function usageCounters(): array
    {
        return [];
    }
}
