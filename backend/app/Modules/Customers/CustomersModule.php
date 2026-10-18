<?php

namespace App\Modules\Customers;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Customer profiles shared by bookings, finance, events and ticketing. */
final class CustomersModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'customers';
    }

    public function name(): string
    {
        return 'Customers & CRM';
    }

    public function description(): string
    {
        return 'Customer profiles, companies and history.';
    }

    public function dependencies(): array
    {
        return ['core'];
    }

    public function icon(): string
    {
        return 'bi-person-vcard';
    }

    public function sortOrder(): int
    {
        return 10;
    }

    public function permissions(): array
    {
        return [
            'customer.view' => 'View customers',
            'customer.create' => 'Create customers',
            'customer.update' => 'Update customers',
            'customer.delete' => 'Delete customers',
            'customer.merge' => 'Find and merge duplicate customers',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'customers', 'label' => 'Customers', 'icon' => 'bi-person-vcard', 'route' => '/customers', 'permission' => 'customer.view', 'section' => 'Front office', 'order' => 20],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('customers', ['namespace' => 'App\Modules\Customers\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'CustomersController::index', ['filter' => 'permission:customer.view']);
            $routes->post('', 'CustomersController::create', ['filter' => 'permission:customer.create']);
            $routes->get('duplicates', 'CustomersController::duplicates', ['filter' => 'permission:customer.merge']);
            $routes->get('(:uuid)', 'CustomersController::show/$1', ['filter' => 'permission:customer.view']);
            $routes->get('(:uuid)/merge/(:uuid)', 'CustomersController::mergePreview/$1/$2', ['filter' => 'permission:customer.merge']);
            $routes->post('(:uuid)/merge', 'CustomersController::merge/$1', ['filter' => 'permission:customer.merge']);
            $routes->put('(:uuid)', 'CustomersController::update/$1', ['filter' => 'permission:customer.update']);
            $routes->delete('(:uuid)', 'CustomersController::delete/$1', ['filter' => 'permission:customer.delete']);
        });
    }

    public function dashboardCards(): array
    {
        return [[
            'key' => 'customers', 'label' => 'Active customers', 'icon' => 'bi-person-vcard',
            'permission' => 'customer.view', 'route' => '/customers',
            'resolve' => static fn (): int => (new Models\CustomerModel())->where('status', 'active')->countAllResults(),
        ]];
    }
}
