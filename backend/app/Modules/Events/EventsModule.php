<?php

namespace App\Modules\Events;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Events\Models\EventModel;
use CodeIgniter\Router\RouteCollection;

/** Events, programmes (tracks, speakers, sessions) and attendees. */
final class EventsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'events';
    }

    public function name(): string
    {
        return 'Events';
    }

    public function description(): string
    {
        return 'Events, programmes, speakers and attendee management.';
    }

    public function dependencies(): array
    {
        return ['customers'];
    }

    public function icon(): string
    {
        return 'bi-calendar-event';
    }

    public function sortOrder(): int
    {
        return 15;
    }

    public function permissions(): array
    {
        return [
            'event.view' => 'View events',
            'event.manage' => 'Create and manage events and programmes',
            'event.publish' => 'Publish, open registration and cancel events',
            'event.attendees.manage' => 'Manage attendees and manual check-in',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'events', 'label' => 'Events', 'icon' => 'bi-calendar-event', 'route' => '/events', 'permission' => 'event.view', 'section' => 'Hospitality', 'order' => 50],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('events', ['namespace' => 'App\Modules\Events\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'EventsController::index', ['filter' => 'permission:event.view']);
            $routes->post('', 'EventsController::create', ['filter' => 'permission:event.manage']);
            $routes->get('(:uuid)', 'EventsController::show/$1', ['filter' => 'permission:event.view']);
            $routes->put('(:uuid)', 'EventsController::update/$1', ['filter' => 'permission:event.manage']);
            $routes->post('(:uuid)/(publish|unpublish|open-registration|close-registration|start|complete|cancel)', 'EventsController::transition/$1/$2', ['filter' => 'permission:event.publish']);
            $routes->post('(:uuid)/tracks', 'EventsController::saveTrack/$1', ['filter' => 'permission:event.manage']);
            $routes->put('(:uuid)/tracks/(:uuid)', 'EventsController::saveTrack/$1/$2', ['filter' => 'permission:event.manage']);
            $routes->post('(:uuid)/speakers', 'EventsController::saveSpeaker/$1', ['filter' => 'permission:event.manage']);
            $routes->put('(:uuid)/speakers/(:uuid)', 'EventsController::saveSpeaker/$1/$2', ['filter' => 'permission:event.manage']);
            $routes->post('(:uuid)/sessions', 'EventsController::saveSession/$1', ['filter' => 'permission:event.manage']);
            $routes->put('(:uuid)/sessions/(:uuid)', 'EventsController::saveSession/$1/$2', ['filter' => 'permission:event.manage']);
            $routes->delete('(:uuid)/(tracks|speakers|sessions)/(:uuid)', 'EventsController::deleteChild/$1/$2/$3', ['filter' => 'permission:event.manage']);
            $routes->get('(:uuid)/attendees', 'EventsController::attendees/$1', ['filter' => 'permission:event.view']);
            $routes->post('(:uuid)/attendees', 'EventsController::addAttendee/$1', ['filter' => 'permission:event.attendees.manage']);
            $routes->put('(:uuid)/attendees/(:uuid)', 'EventsController::updateAttendee/$1/$2', ['filter' => 'permission:event.attendees.manage']);
        });
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->get('(:segment)/events', '\App\Modules\Events\Controllers\PublicEventsController::index/$1');
        $routes->get('(:segment)/events/(:segment)', '\App\Modules\Events\Controllers\PublicEventsController::show/$1/$2');
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('events', '\App\Modules\Events\Controllers\PortalEventsController::index');
    }

    public function dashboardCards(): array
    {
        return [[
            'key' => 'events-upcoming', 'label' => 'Upcoming events', 'icon' => 'bi-calendar-event', 'permission' => 'event.view', 'route' => '/events',
            'resolve' => static fn (): int => (new EventModel())->where('ends_at >=', date('Y-m-d H:i:s'))->where('starts_at <=', date('Y-m-d H:i:s', strtotime('+30 days')))
                ->whereNotIn('status', ['draft', 'cancelled', 'completed'])->countAllResults(),
        ]];
    }
}
