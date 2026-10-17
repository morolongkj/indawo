<?php

namespace App\Modules\Marketplace;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/**
 * Public marketplace discovery and tenant participation settings.
 */
final class MarketplaceModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'marketplace';
    }

    public function name(): string
    {
        return 'Marketplace';
    }

    public function description(): string
    {
        return 'List your venues on the Indawo public marketplace.';
    }

    public function dependencies(): array
    {
        return ['bookings'];
    }

    public function icon(): string
    {
        return 'bi-shop';
    }

    public function sortOrder(): int
    {
        return 24;
    }

    public function permissions(): array
    {
        return [
            'marketplace.manage' => 'Manage marketplace listing',
        ];
    }

    public function settingsSections(): array
    {
        return [[
            'key' => 'marketplace', 'label' => 'Marketplace listing', 'icon' => 'bi-shop',
            'route' => '/settings/marketplace', 'permission' => 'marketplace.manage', 'order' => 50,
        ]];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('marketplace/commissions', '\App\Modules\Marketplace\Controllers\MarketplaceBillingController::commissions', ['filter' => 'permission:marketplace.manage']);
        $routes->get('marketplace/promotions', '\App\Modules\Marketplace\Controllers\MarketplaceBillingController::promotions', ['filter' => 'permission:marketplace.manage']);
        $routes->get('marketplace/profile', '\App\Modules\Marketplace\Controllers\MarketplaceSettingsController::show', ['filter' => 'permission:marketplace.manage']);
        $routes->put('marketplace/profile', '\App\Modules\Marketplace\Controllers\MarketplaceSettingsController::update', ['filter' => 'permission:marketplace.manage']);
    }
}
