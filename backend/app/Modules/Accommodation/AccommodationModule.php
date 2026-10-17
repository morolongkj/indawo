<?php

namespace App\Modules\Accommodation;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Accommodation specialises Resources + Bookings for night-based stays. */
final class AccommodationModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'accommodation';
    }

    public function name(): string
    {
        return 'Accommodation';
    }

    public function description(): string
    {
        return 'Room types, rates, night stays, check-in and check-out.';
    }

    public function dependencies(): array
    {
        return ['resources', 'bookings', 'customers', 'branches'];
    }

    public function icon(): string
    {
        return 'bi-house-door';
    }

    public function sortOrder(): int
    {
        return 13;
    }

    public function permissions(): array
    {
        return [
            'accommodation.view' => 'View accommodation dashboard', 'accommodation.manage' => 'Manage accommodation settings',
            'accommodation.room_types.view' => 'View room types', 'accommodation.room_types.manage' => 'Manage room types',
            'accommodation.rooms.view' => 'View rooms', 'accommodation.rooms.manage' => 'Manage rooms',
            'accommodation.rate_plans.view' => 'View rate plans', 'accommodation.rate_plans.manage' => 'Manage rate plans',
            'accommodation.rates.view' => 'View rates', 'accommodation.rates.manage' => 'Manage rates',
            'accommodation.stays.view' => 'View stays', 'accommodation.stays.create' => 'Create stays',
            'accommodation.stays.edit' => 'Edit stays', 'accommodation.stays.cancel' => 'Cancel stays',
            'accommodation.checkin' => 'Check guests in', 'accommodation.checkout' => 'Check guests out',
            'accommodation.guests.view' => 'View guests', 'accommodation.guests.manage' => 'Manage guests',
            'accommodation.availability.view' => 'View accommodation availability',
        ];
    }

    public function features(): array
    {
        return [
            'early_checkin' => ['name' => 'Early check-in', 'description' => 'Offer early check-in as a paid extra.', 'default' => false],
            'late_checkout' => ['name' => 'Late checkout', 'description' => 'Offer late checkout as a paid extra.', 'default' => false],
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'accommodation', 'label' => 'Accommodation', 'icon' => 'bi-house-door', 'route' => '/accommodation', 'permission' => 'accommodation.view', 'section' => 'Hospitality', 'order' => 40],
        ];
    }

    public function settingsSections(): array
    {
        return [['key' => 'accommodation', 'label' => 'Accommodation', 'icon' => 'bi-house-door', 'route' => '/settings/accommodation', 'permission' => 'accommodation.manage', 'order' => 44]];
    }

    public function defaultConfiguration(): array
    {
        return ['default_check_in_time' => '14:00', 'default_check_out_time' => '10:00', 'minimum_age_to_book' => 18, 'children_age_limit' => 12, 'public_booking_enabled' => true, 'allocate_on_booking' => false];
    }

    public function routes(RouteCollection $routes): void
    {
        $ns = 'App\\Modules\\Accommodation\\Controllers';
        $routes->group('accommodation', ['namespace' => $ns], static function (RouteCollection $routes): void {
            $routes->get('dashboard', 'AccommodationController::dashboard', ['filter' => 'permission:accommodation.view']);
            $routes->get('settings', 'AccommodationController::settings', ['filter' => 'permission:accommodation.manage']);
            $routes->put('settings', 'AccommodationController::updateSettings', ['filter' => 'permission:accommodation.manage']);
            $routes->get('search', 'AccommodationController::search', ['filter' => 'permission:accommodation.availability.view']);
            foreach ([
                'room-types' => ['RoomTypesController', 'accommodation.room_types.view', 'accommodation.room_types.manage'],
                'rooms' => ['RoomsController', 'accommodation.rooms.view', 'accommodation.rooms.manage'],
                'rate-plans' => ['RatePlansController', 'accommodation.rate_plans.view', 'accommodation.rate_plans.manage'],
                'rates' => ['RatesController', 'accommodation.rates.view', 'accommodation.rates.manage'],
                'extras' => ['ExtrasController', 'accommodation.view', 'accommodation.manage'],
            ] as $path => [$controller, $viewPermission, $managePermission]) {
                $routes->get($path, "{$controller}::index", ['filter' => "permission:{$viewPermission}"]);
                $routes->post($path, "{$controller}::create", ['filter' => "permission:{$managePermission}"]);
                $routes->put($path . '/(:uuid)', "{$controller}::update/$1", ['filter' => "permission:{$managePermission}"]);
                $routes->delete($path . '/(:uuid)', "{$controller}::delete/$1", ['filter' => "permission:{$managePermission}"]);
            }
            $routes->get('stays', 'StaysController::index', ['filter' => 'permission:accommodation.stays.view']);
            $routes->post('stays', 'StaysController::create', ['filter' => 'permission:accommodation.stays.create']);
            $routes->get('stays/(:uuid)', 'StaysController::show/$1', ['filter' => 'permission:accommodation.stays.view']);
            $routes->post('stays/(:uuid)/allocate', 'StaysController::allocate/$1', ['filter' => 'permission:accommodation.stays.edit']);
            $routes->post('stays/(:uuid)/check-in', 'StaysController::checkIn/$1', ['filter' => 'permission:accommodation.checkin']);
            $routes->post('stays/(:uuid)/check-out', 'StaysController::checkOut/$1', ['filter' => 'permission:accommodation.checkout']);
            $routes->post('stays/(:uuid)/cancel', 'StaysController::cancel/$1', ['filter' => 'permission:accommodation.stays.cancel']);
            $routes->post('stays/(:uuid)/no-show', 'StaysController::noShow/$1', ['filter' => 'permission:accommodation.stays.edit']);
            $routes->put('stays/(:uuid)/guests/(:uuid)', 'StaysController::assignGuest/$1/$2', ['filter' => 'permission:accommodation.guests.manage']);
        });
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('stays', '\App\Modules\Accommodation\Controllers\PortalStaysController::index');
        $routes->get('stays/(:uuid)', '\App\Modules\Accommodation\Controllers\PortalStaysController::show/$1');
    }

    public function extensions(): array
    {
        return ['finance.booking_lines' => [\App\Modules\Accommodation\Services\StayExtrasLineProvider::class]];
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->group('(:segment)/stays', ['namespace' => 'App\\Modules\\Accommodation\\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('search', 'PublicAccommodationController::search');
            $routes->get('room-types/(:uuid)', 'PublicAccommodationController::roomType/$1');
            $routes->get('extras', 'PublicAccommodationController::extras');
            $routes->post('quote', 'PublicAccommodationController::quote');
            $routes->post('book', 'PublicAccommodationController::book');
        });
    }
}
