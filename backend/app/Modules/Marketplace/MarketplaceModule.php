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
            'marketplace.reviews.manage' => 'Moderate and reply to customer reviews',
        ];
    }

    public function settingsSections(): array
    {
        return [[
            'key' => 'marketplace', 'label' => 'Marketplace listing', 'icon' => 'bi-shop',
            'route' => '/settings/marketplace', 'permission' => 'marketplace.manage', 'order' => 50,
        ]];
    }

    public function defaultConfiguration(): array
    {
        return ['review_moderation' => false];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'reviews', 'label' => 'Reviews', 'icon' => 'bi-star', 'route' => '/reviews', 'permission' => 'marketplace.reviews.manage', 'section' => 'Insights', 'order' => 60],
        ];
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->get('(:segment)/reviews', '\App\Modules\Marketplace\Controllers\ReviewsController::publicIndex');
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('reviews', '\App\Modules\Marketplace\Controllers\ReviewsController::portalIndex');
        $routes->post('reviews', '\App\Modules\Marketplace\Controllers\ReviewsController::portalCreate');
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('marketplace/commissions', '\App\Modules\Marketplace\Controllers\MarketplaceBillingController::commissions', ['filter' => 'permission:marketplace.manage']);
        $routes->get('marketplace/promotions', '\App\Modules\Marketplace\Controllers\MarketplaceBillingController::promotions', ['filter' => 'permission:marketplace.manage']);
        $routes->get('marketplace/reviews', '\App\Modules\Marketplace\Controllers\ReviewsController::index', ['filter' => 'permission:marketplace.reviews.manage']);
        $routes->post('marketplace/reviews/(:uuid)/status', '\App\Modules\Marketplace\Controllers\ReviewsController::moderate/$1', ['filter' => 'permission:marketplace.reviews.manage']);
        $routes->put('marketplace/reviews/(:uuid)/response', '\App\Modules\Marketplace\Controllers\ReviewsController::respond/$1', ['filter' => 'permission:marketplace.reviews.manage']);
        $routes->get('marketplace/profile', '\App\Modules\Marketplace\Controllers\MarketplaceSettingsController::show', ['filter' => 'permission:marketplace.manage']);
        $routes->put('marketplace/profile', '\App\Modules\Marketplace\Controllers\MarketplaceSettingsController::update', ['filter' => 'permission:marketplace.manage']);
    }
}
