<?php

namespace App\Modules\Portal;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/**
 * Customer self-service portal: passwordless access and profile. Business
 * modules contribute their own portal endpoints (portalRoutes), so the
 * portal only ever shows sections for modules the organisation has enabled.
 */
final class PortalModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'portal';
    }

    public function name(): string
    {
        return 'Customer portal';
    }

    public function description(): string
    {
        return 'Passwordless customer self-service for bookings, invoices, payments and tickets.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function icon(): string
    {
        return 'bi-person-badge';
    }

    public function sortOrder(): int
    {
        return 4;
    }

    public function features(): array
    {
        return [
            'customer_google_sign_in' => ['name' => 'Sign in with Google', 'description' => 'Customers can sign in to, or create, their portal account with Google.', 'default' => true],
        ];
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->post('(:segment)/portal/request-link', '\App\Modules\Portal\Controllers\PortalAuthController::requestLink/$1', ['filter' => 'throttle:auth']);
        $routes->get('(:segment)/portal/options', '\App\Modules\Portal\Controllers\PortalAuthController::options/$1');
        $routes->post('(:segment)/portal/google', '\App\Modules\Portal\Controllers\PortalAuthController::google/$1', ['filter' => 'throttle:auth']);
        $routes->post('(:segment)/portal/session', '\App\Modules\Portal\Controllers\PortalAuthController::session/$1', ['filter' => 'throttle:auth']);
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('me', '\App\Modules\Portal\Controllers\PortalController::me');
        $routes->put('me', '\App\Modules\Portal\Controllers\PortalController::update');
    }
}
