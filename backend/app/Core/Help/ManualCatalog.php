<?php

namespace App\Core\Help;

/**
 * User manuals. Every manual is an ordered list of sections from one shared
 * library (app/Views/manuals/sections/<key>.php), so a how-to is written once
 * and appears in every manual that needs it.
 *
 * A section declares the permissions that unlock it (any of them) and the
 * module it documents, so a manual can be trimmed to what a user can
 * actually see. Role manuals follow Config\Indawo::$roleTemplates.
 */
final class ManualCatalog
{
    /**
     * key => [title, permissions (any of; [] = everyone), module (null = always)]
     *
     * @var array<string, array{0: string, 1: list<string>, 2: ?string}>
     */
    public const SECTIONS = [
        // ---- everyone
        'getting-started' => ['Getting started', [], null],
        'dashboard' => ['Your dashboard', ['dashboard.view'], null],
        // ---- front office
        'customers' => ['Customers', ['customer.view'], 'customers'],
        'customer-merge' => ['Finding and merging duplicate customers', ['customer.merge'], 'customers'],
        'bookings' => ['Bookings', ['booking.view'], 'bookings'],
        'online-requests' => ['Online booking requests and packages', ['booking.approve', 'booking.view'], 'bookings'],
        'recurring-bookings' => ['Recurring bookings', ['booking.create'], 'bookings'],
        'calendar' => ['The booking calendar', ['calendar.view'], 'bookings'],
        // ---- hospitality
        'accommodation' => ['Accommodation: stays, arrivals and departures', ['accommodation.view', 'accommodation.stays.view'], 'accommodation'],
        'accommodation-setup' => ['Accommodation set-up: room types, rooms and rates', ['accommodation.manage', 'accommodation.room_types.manage', 'accommodation.rates.manage'], 'accommodation'],
        'housekeeping-my-rooms' => ['Cleaning your rooms', ['housekeeping.tasks.start', 'housekeeping.tasks.complete'], 'housekeeping'],
        'housekeeping-supervision' => ['Running housekeeping', ['housekeeping.tasks.assign', 'housekeeping.inspect', 'housekeeping.manage'], 'housekeeping'],
        'housekeeping-front-desk' => ['Room readiness for the front desk', ['housekeeping.view'], 'housekeeping'],
        'events' => ['Events and programmes', ['event.view'], 'events'],
        'tickets' => ['Tickets and box office', ['ticket.view', 'ticket.sell', 'ticket.manage'], 'ticketing'],
        'ticket-scanner' => ['Scanning tickets at the door', ['ticket.scan'], 'ticketing'],
        'catering' => ['Catering menus, packages and orders', ['catering.view'], 'catering'],
        'kitchen' => ['The kitchen schedule', ['catering.kitchen'], 'catering'],
        // ---- operations
        'tasks' => ['Your tasks', ['operations.task.view'], 'operations'],
        'operations-planning' => ['Teams and task templates', ['operations.task.manage', 'operations.team.manage'], 'operations'],
        'resources' => ['Resources, prices and closures', ['resource.view'], 'resources'],
        'documents' => ['Documents', ['document.view'], 'documents'],
        // ---- finance
        'quotations' => ['Quotations', ['finance.quotation.manage', 'finance.view'], 'finance'],
        'invoices' => ['Invoices and credit notes', ['finance.view'], 'finance'],
        'payments' => ['Payments, proof of payment, receipts and refunds', ['payment.view', 'payment.record'], 'payments'],
        // ---- insights
        'reports' => ['Reports', ['report.view'], 'reporting'],
        'reviews' => ['Customer reviews', ['marketplace.reviews.manage'], 'marketplace'],
        // ---- administration
        'organisation-settings' => ['Organisation settings and branding', ['organisation.update', 'organisation.branding'], null],
        'custom-domains' => ['Custom domains', ['organisation.domains'], null],
        'booking-policies' => ['Booking policies and packages', ['booking.approve', 'booking.packages.manage'], 'bookings'],
        'users-roles' => ['Users, roles and branch access', ['user.view', 'role.view'], null],
        'branches' => ['Branches', ['branch.view'], 'branches'],
        'modules-features' => ['Modules, features and your subscription', ['module.view', 'feature.manage', 'subscription.view'], null],
        'marketplace-listing' => ['Your marketplace listing', ['marketplace.manage'], 'marketplace'],
        'notifications' => ['Notifications', ['notification.view', 'notification.settings'], 'notifications'],
        'audit-log' => ['The audit log', ['audit.view'], null],
        // ---- platform and customers
        'platform' => ['Running the Indawo platform', [], null],
        'customer-booking' => ['Booking online', [], null],
        'customer-portal' => ['Your customer portal', [], null],
        // ---- always last
        'help' => ['Getting help', [], null],
    ];

    /**
     * Role manuals: slug => [title, who it is for, ordered section keys].
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public const ROLES = [
        'organisation_admin' => ['Organisation Admin', 'You set the organisation up and have access to everything it has enabled.', [
            'getting-started', 'dashboard', 'organisation-settings', 'custom-domains', 'modules-features', 'branches', 'users-roles', 'booking-policies',
            'customers', 'customer-merge', 'bookings', 'online-requests', 'recurring-bookings', 'calendar', 'resources', 'accommodation-setup', 'accommodation',
            'housekeeping-supervision', 'events', 'tickets', 'catering', 'kitchen', 'operations-planning', 'tasks', 'documents',
            'quotations', 'invoices', 'payments', 'reports', 'reviews', 'marketplace-listing', 'notifications', 'audit-log', 'help',
        ]],
        'branch_manager' => ['Branch Manager', 'You run day-to-day operations for your branches.', [
            'getting-started', 'dashboard', 'customers', 'customer-merge', 'bookings', 'online-requests', 'recurring-bookings', 'calendar', 'resources',
            'accommodation-setup', 'accommodation', 'housekeeping-supervision', 'events', 'catering', 'kitchen', 'operations-planning', 'tasks',
            'documents', 'reports', 'help',
        ]],
        'booking_officer' => ['Booking Officer', 'You create and manage bookings and quotations.', [
            'getting-started', 'dashboard', 'customers', 'bookings', 'online-requests', 'recurring-bookings', 'calendar', 'quotations', 'documents', 'help',
        ]],
        'receptionist' => ['Receptionist', 'You run the front desk: walk-ins, arrivals, check-in and check-out.', [
            'getting-started', 'dashboard', 'customers', 'bookings', 'calendar', 'accommodation', 'housekeeping-front-desk', 'payments', 'help',
        ]],
        'event_manager' => ['Event Manager', 'You plan events, their programmes and ticket sales.', [
            'getting-started', 'dashboard', 'events', 'tickets', 'ticket-scanner', 'customers', 'bookings', 'calendar', 'documents', 'help',
        ]],
        'kitchen_manager' => ['Kitchen Manager', 'You run menus, catering orders and the kitchen schedule.', [
            'getting-started', 'dashboard', 'catering', 'kitchen', 'help',
        ]],
        'finance_officer' => ['Finance Officer', 'You handle quotations, invoices, payments, refunds and financial reports.', [
            'getting-started', 'dashboard', 'quotations', 'invoices', 'payments', 'reports', 'customers', 'bookings', 'help',
        ]],
        'facilities_manager' => ['Facilities Manager', 'You look after resources, maintenance, housekeeping and operational tasks.', [
            'getting-started', 'dashboard', 'resources', 'calendar', 'housekeeping-supervision', 'operations-planning', 'tasks', 'help',
        ]],
        'housekeeper' => ['Housekeeper', 'You clean and prepare the rooms assigned to you and report problems.', [
            'getting-started', 'housekeeping-my-rooms', 'help',
        ]],
        'housekeeping_supervisor' => ['Housekeeping Supervisor', 'You plan, assign and inspect room cleaning.', [
            'getting-started', 'dashboard', 'housekeeping-supervision', 'housekeeping-my-rooms', 'help',
        ]],
        'ticket_scanner' => ['Ticket Scanner', 'You check tickets at the event entrance.', [
            'getting-started', 'ticket-scanner', 'help',
        ]],
        'staff' => ['Staff', 'You work on tasks assigned to you or your team.', [
            'getting-started', 'dashboard', 'tasks', 'help',
        ]],
    ];

    /** Manuals outside the organisation's staff roles. */
    public const SPECIAL = [
        'super_admin' => ['Platform Super Admin', 'You operate the Indawo platform: organisations, plans, modules and marketplace revenue.', ['platform', 'help']],
        'customer' => ['Customer', 'You book with an organisation on Indawo and manage your bookings online.', ['customer-booking', 'customer-portal', 'help']],
    ];

    /** @return array{key: string, title: string, audience: string, sections: list<string>}|null */
    public static function manual(string $key): ?array
    {
        $definition = self::ROLES[$key] ?? self::SPECIAL[$key] ?? null;

        return $definition === null ? null : ['key' => $key, 'title' => $definition[0], 'audience' => $definition[1], 'sections' => $definition[2]];
    }

    /** @return list<string> every manual key: staff roles, then the platform and customer manuals */
    public static function keys(): array
    {
        return [...array_keys(self::ROLES), ...array_keys(self::SPECIAL)];
    }
}
