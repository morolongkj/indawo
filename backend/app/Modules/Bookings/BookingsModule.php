<?php

namespace App\Modules\Bookings;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Services\BookingOccupancyProvider;
use CodeIgniter\Router\RouteCollection;

/** Commercial reservations and their resource occupancy. */
final class BookingsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'bookings';
    }

    public function name(): string
    {
        return 'Bookings';
    }

    public function description(): string
    {
        return 'Booking engine, calendar and public booking portal.';
    }

    public function dependencies(): array
    {
        return ['resources', 'customers'];
    }

    public function icon(): string
    {
        return 'bi-calendar-check';
    }

    public function sortOrder(): int
    {
        return 12;
    }

    public function permissions(): array
    {
        return [
            'booking.view' => 'View bookings',
            'booking.create' => 'Create bookings',
            'booking.update' => 'Update bookings',
            'booking.approve' => 'Approve bookings',
            'booking.cancel' => 'Cancel bookings',
            'booking.checkin' => 'Check in / check out bookings',
            'calendar.view' => 'View the booking calendar',
            'booking.packages.manage' => 'Manage reusable booking packages',
        ];
    }

    public function features(): array
    {
        return [
            'public_booking' => ['name' => 'Public booking page', 'description' => 'Customers can book online from your public page.', 'default' => true],
            'guest_checkout' => ['name' => 'Guest checkout', 'description' => 'Allow public bookings without a customer account.', 'default' => true],
            'recurring_bookings' => ['name' => 'Recurring bookings', 'description' => 'Repeat bookings on a schedule.', 'default' => false],
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'bookings', 'label' => 'Bookings', 'icon' => 'bi-calendar-check', 'route' => '/bookings', 'permission' => 'booking.view', 'section' => 'Front office', 'order' => 10],
            ['key' => 'calendar', 'label' => 'Calendar', 'icon' => 'bi-calendar3', 'route' => '/calendar', 'permission' => 'calendar.view', 'section' => 'Front office', 'order' => 11],
        ];
    }

    public function settingsSections(): array
    {
        return [[
            'key' => 'booking-settings', 'label' => 'Booking policies', 'icon' => 'bi-calendar2-check',
            'route' => '/settings/booking-policies', 'permission' => 'booking.approve', 'order' => 42,
        ], [
            'key' => 'booking-packages', 'label' => 'Booking packages', 'icon' => 'bi-box2-heart',
            'route' => '/settings/booking-packages', 'permission' => 'booking.packages.manage', 'order' => 43,
        ]];
    }

    public function defaultConfiguration(): array
    {
        return [
            'public_policy' => 'manual_approval',
            'default_hold_minutes' => 60,
            'customer_cancellation' => 'before_confirmation',
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('booking-settings', '\App\Modules\Bookings\Controllers\BookingSettingsController::show', ['filter' => 'permission:booking.approve']);
        $routes->put('booking-settings', '\App\Modules\Bookings\Controllers\BookingSettingsController::update', ['filter' => 'permission:booking.approve']);
        $routes->get('booking-calendar', '\App\Modules\Bookings\Controllers\BookingsController::calendar', ['filter' => 'permission:calendar.view']);
        $routes->get('booking-packages', '\App\Modules\Bookings\Controllers\PackagesController::index', ['filter' => 'permission:booking.view']);
        $routes->post('booking-packages', '\App\Modules\Bookings\Controllers\PackagesController::save', ['filter' => 'permission:booking.packages.manage']);
        $routes->get('booking-packages/(:uuid)', '\App\Modules\Bookings\Controllers\PackagesController::show/$1', ['filter' => 'permission:booking.view']);
        $routes->put('booking-packages/(:uuid)', '\App\Modules\Bookings\Controllers\PackagesController::save/$1', ['filter' => 'permission:booking.packages.manage']);
        $routes->group('booking-series', ['namespace' => 'App\Modules\Bookings\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'BookingSeriesController::index', ['filter' => 'permission:booking.view']);
            $routes->post('preview', 'BookingSeriesController::preview', ['filter' => 'permission:booking.create']);
            $routes->post('', 'BookingSeriesController::create', ['filter' => 'permission:booking.create']);
            $routes->get('(:uuid)', 'BookingSeriesController::show/$1', ['filter' => 'permission:booking.view']);
            $routes->post('(:uuid)/cancel', 'BookingSeriesController::cancel/$1', ['filter' => 'permission:booking.cancel']);
        });
        $routes->group('bookings', ['namespace' => 'App\Modules\Bookings\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'BookingsController::index', ['filter' => 'permission:booking.view']);
            $routes->post('', 'BookingsController::create', ['filter' => 'permission:booking.create']);
            $routes->get('(:uuid)', 'BookingsController::show/$1', ['filter' => 'permission:booking.view']);
            $routes->put('(:uuid)', 'BookingsController::update/$1', ['filter' => 'permission:booking.update']);
            $routes->post('(:uuid)/submit', 'BookingsController::submit/$1', ['filter' => 'permission:booking.update']);
            $routes->post('(:uuid)/confirm', 'BookingsController::confirm/$1', ['filter' => 'permission:booking.approve']);
            $routes->post('(:uuid)/cancel', 'BookingsController::cancel/$1', ['filter' => 'permission:booking.cancel']);
            $routes->post('(:uuid)/(check-in|start|complete|no-show)', 'BookingsController::transition/$1/$2', ['filter' => 'permission:booking.checkin']);
        });
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->group('(:segment)', ['namespace' => 'App\Modules\Bookings\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('booking-options', 'PublicBookingsController::options');
            $routes->post('availability', 'PublicBookingsController::availability');
            $routes->post('pricing/quote', 'PublicBookingsController::quote');
            $routes->post('bookings', 'PublicBookingsController::create');
            $routes->post('package-bookings/quote', 'PublicBookingsController::packageQuote');
            $routes->post('package-bookings', 'PublicBookingsController::packageCreate');
            $routes->get('offered-packages', 'PublicBookingsController::offeredPackages/$1');
            $routes->post('offered-packages/(:uuid)/quote', 'PublicBookingsController::offeredPackageQuote/$1/$2');
            $routes->post('offered-packages/(:uuid)/request', 'PublicBookingsController::offeredPackageRequest/$1/$2');
        });
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('bookings', '\App\Modules\Bookings\Controllers\PortalBookingsController::index');
        $routes->get('bookings/(:uuid)', '\App\Modules\Bookings\Controllers\PortalBookingsController::show/$1');
        $routes->post('bookings/(:uuid)/cancel', '\App\Modules\Bookings\Controllers\PortalBookingsController::cancel/$1');
    }

    public function extensions(): array
    {
        return ['resources.occupancy' => [BookingOccupancyProvider::class]];
    }

    public function dashboardCards(): array
    {
        return [
            [
                'key' => 'bookings-today', 'label' => 'Bookings today', 'icon' => 'bi-calendar-check',
                'permission' => 'booking.view', 'route' => '/bookings',
                'resolve' => static fn (): int => (new BookingModel())
                    ->where('starts_at <=', date('Y-m-d 23:59:59'))->where('ends_at >=', date('Y-m-d 00:00:00'))
                    ->whereNotIn('status', ['draft', 'cancelled', 'no_show'])->countAllResults(),
            ],
            [
                'key' => 'pending-bookings', 'label' => 'Pending bookings', 'icon' => 'bi-hourglass-split',
                'permission' => 'booking.view', 'route' => '/bookings',
                'resolve' => static fn (): int => (new BookingModel())->where('status', 'pending')->countAllResults(),
            ],
        ];
    }

    public function usageCounters(): array
    {
        return ['monthly_transactions' => static fn (): int => (new BookingModel())
            ->where('created_at >=', date('Y-m-01 00:00:00'))->countAllResults()];
    }
}
