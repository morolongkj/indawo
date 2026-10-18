<?php

namespace Config;

use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\FrameworkException;
use CodeIgniter\HotReloader\HotReloader;
use App\Modules\Housekeeping\Services\HousekeepingIntegration;

/*
 * --------------------------------------------------------------------
 * Application Events
 * --------------------------------------------------------------------
 * Events allow you to tap into the execution of the program without
 * modifying or extending core files. This file provides a central
 * location to define your events, though they can always be added
 * at run-time, also, if needed.
 *
 * You create code that can execute by subscribing to events with
 * the 'on()' method. This accepts any form of callable, including
 * Closures, that will be executed when the event is triggered.
 *
 * Example:
 *      Events::on('create', [$myInstance, 'myMethod']);
 */

Events::on('pre_system', static function (): void {
    if (ENVIRONMENT !== 'testing') {
        $value = ini_get('zlib.output_compression');

        if (filter_var($value, FILTER_VALIDATE_BOOLEAN) || (int) $value > 0) {
            throw FrameworkException::forEnabledZlibOutputCompression();
        }

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        ob_start(static fn ($buffer) => $buffer);
    }

    /*
     * --------------------------------------------------------------------
     * Debug Toolbar Listeners.
     * --------------------------------------------------------------------
     * If you delete, they will no longer be collected.
     */
    if (CI_DEBUG && ! is_cli()) {
        Events::on('DBQuery', 'CodeIgniter\Debug\Toolbar\Collectors\Database::collect');
        service('toolbar')->respond();
        // Hot Reload route - for framework use on the hot reloader.
        if (ENVIRONMENT === 'development') {
            service('routes')->get('__hot-reload', static function (): void {
                (new HotReloader())->run();
            });
        }
    }
});

Events::on('accommodation.roomCheckedOut', [HousekeepingIntegration::class, 'checkout']);

// Stays follow their booking when it is confirmed (e.g. by a deposit) or cancelled elsewhere.
Events::on('booking.statusChanged', [\App\Modules\Accommodation\Services\AccommodationIntegration::class, 'onBookingStatusChanged']);

// Catering ordered with a public package booking follows that booking
// (registered before Finance so automatic invoices include the meals).
Events::on('booking.statusChanged', [\App\Modules\Catering\Services\CateringOrderService::class, 'onBookingStatusChanged']);

// Finance consumes booking lifecycle changes (optional automatic invoicing).
Events::on('booking.statusChanged', [\App\Modules\Finance\Services\FinanceIntegration::class, 'onBookingStatusChanged']);

// Ticketing issues tickets once Payments settles the ticket order's invoice.
Events::on('invoice.settlementChanged', [\App\Modules\Ticketing\Services\TicketOrderService::class, 'onInvoiceSettlement']);

// Notifications subscribe to domain events (each listener checks module enablement).
\App\Modules\Notifications\Services\NotificationListeners::register();

// Operations generates task lists from templates when bookings confirm or events publish.
Events::on('booking.statusChanged', static function (array $e): void {
    if (($e['to'] ?? null) === 'confirmed') {
        \App\Modules\Operations\Services\OperationsService::onDomainEvent('booking_confirmed', $e);
    }
});
Events::on('event.statusChanged', static function (array $e): void {
    if (in_array($e['to'] ?? null, ['published', 'registration_open'], true) && ! in_array($e['from'] ?? null, ['published', 'registration_open', 'sold_out'], true)) {
        \App\Modules\Operations\Services\OperationsService::onDomainEvent('event_published', $e);
    }
});

// Marketplace commissions follow the booking and ticket lifecycle.
Events::on('booking.statusChanged', [\App\Modules\Marketplace\Services\CommissionService::class, 'onBookingStatusChanged']);
Events::on('ticket.issued', [\App\Modules\Marketplace\Services\CommissionService::class, 'onTicketsIssued']);
Events::on('ticket.orderClosed', [\App\Modules\Marketplace\Services\CommissionService::class, 'onTicketOrderClosed']);
