<?php

namespace App\Modules\Ticketing;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Ticketing\Models\TicketModel;
use CodeIgniter\Router\RouteCollection;

/** Ticket types, orders, secure QR tickets and door scanning. */
final class TicketingModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'ticketing';
    }

    public function name(): string
    {
        return 'Ticketing';
    }

    public function description(): string
    {
        return 'Ticket types, online sales, secure QR tickets and mobile door scanning.';
    }

    public function dependencies(): array
    {
        return ['events', 'customers', 'payments'];
    }

    public function icon(): string
    {
        return 'bi-ticket-perforated';
    }

    public function sortOrder(): int
    {
        return 16;
    }

    public function permissions(): array
    {
        return [
            'ticket.view' => 'View tickets and orders',
            'ticket.manage' => 'Manage ticket types',
            'ticket.sell' => 'Sell / issue tickets',
            'ticket.scan' => 'Scan and check in tickets',
            'ticket.refund' => 'Cancel and refund tickets',
        ];
    }

    public function features(): array
    {
        return [
            'ticket_refunds' => ['name' => 'Ticket refunds', 'description' => 'Allow staff to cancel and refund paid tickets.', 'default' => true],
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'tickets', 'label' => 'Tickets', 'icon' => 'bi-ticket-perforated', 'route' => '/tickets', 'permission' => 'ticket.view', 'section' => 'Hospitality', 'order' => 51],
            ['key' => 'scanner', 'label' => 'Ticket scanner', 'icon' => 'bi-qr-code-scan', 'route' => '/tickets/scan', 'permission' => 'ticket.scan', 'section' => 'Hospitality', 'order' => 52],
        ];
    }

    public function defaultConfiguration(): array
    {
        return ['reservation_minutes' => 30];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('', ['namespace' => 'App\Modules\Ticketing\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('events/(:uuid)/ticket-types', 'TicketingController::types/$1', ['filter' => 'permission:ticket.view']);
            $routes->post('events/(:uuid)/ticket-types', 'TicketingController::saveType/$1', ['filter' => 'permission:ticket.manage']);
            $routes->put('events/(:uuid)/ticket-types/(:uuid)', 'TicketingController::saveType/$1/$2', ['filter' => 'permission:ticket.manage']);
            $routes->get('scannable-events', 'TicketingController::scannableEvents', ['filter' => 'permission:ticket.scan']);
            $routes->post('events/(:uuid)/scan', 'TicketingController::scan/$1', ['filter' => 'permission:ticket.scan']);
            $routes->get('events/(:uuid)/scan-stats', 'TicketingController::scanStats/$1', ['filter' => 'permission:ticket.scan']);
            $routes->get('ticket-orders', 'TicketingController::orders', ['filter' => 'permission:ticket.view']);
            $routes->post('ticket-orders', 'TicketingController::sell', ['filter' => 'permission:ticket.sell']);
            $routes->get('ticket-orders/(:uuid)', 'TicketingController::order/$1', ['filter' => 'permission:ticket.view']);
            $routes->post('ticket-orders/(:uuid)/cancel', 'TicketingController::cancelOrder/$1', ['filter' => 'permission:ticket.refund']);
            $routes->get('tickets', 'TicketingController::tickets', ['filter' => 'permission:ticket.view']);
            $routes->get('tickets/(:uuid)', 'TicketingController::ticket/$1', ['filter' => 'permission:ticket.view']);
            $routes->get('tickets/(:uuid)/pdf', 'TicketingController::ticketPdf/$1', ['filter' => 'permission:ticket.view']);
        });
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->get('(:segment)/events/(:segment)/tickets', '\App\Modules\Ticketing\Controllers\PublicTicketsController::types/$1/$2');
        $routes->post('(:segment)/events/(:segment)/orders', '\App\Modules\Ticketing\Controllers\PublicTicketsController::order/$1/$2');
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('tickets', '\App\Modules\Ticketing\Controllers\PortalTicketsController::tickets');
        $routes->get('tickets/(:uuid)', '\App\Modules\Ticketing\Controllers\PortalTicketsController::ticket/$1');
        $routes->get('tickets/(:uuid)/pdf', '\App\Modules\Ticketing\Controllers\PortalTicketsController::pdf/$1');
        $routes->get('ticket-orders', '\App\Modules\Ticketing\Controllers\PortalTicketsController::orders');
    }

    public function dashboardCards(): array
    {
        return [[
            'key' => 'tickets-sold', 'label' => 'Tickets issued (30 days)', 'icon' => 'bi-ticket-perforated', 'permission' => 'ticket.view', 'route' => '/tickets',
            'resolve' => static fn (): int => (new TicketModel())->whereIn('status', ['issued', 'checked_in'])->where('issued_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))->countAllResults(),
        ]];
    }
}
