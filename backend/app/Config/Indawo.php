<?php

namespace Config;

use App\Modules;
use CodeIgniter\Config\BaseConfig;

/**
 * Indawo platform configuration. Values can be overridden from .env using
 * the "indawo." prefix, e.g. indawo.jwtSecret = ...
 */
class Indawo extends BaseConfig
{
    /**
     * THE module registry. This is the only place modules are listed; every
     * other part of the system (routes, permissions, navigation, plans,
     * settings, dashboards) is derived from these manifests.
     *
     * @var list<class-string<\App\Core\Modules\ModuleDefinition>>
     */
    public array $modules = [
        Modules\Core\CoreModule::class,
        Modules\Organisations\OrganisationsModule::class,
        Modules\Branches\BranchesModule::class,
        Modules\Users\UsersModule::class,
        Modules\Portal\PortalModule::class,
        Modules\Customers\CustomersModule::class,
        Modules\Resources\ResourcesModule::class,
        Modules\Bookings\BookingsModule::class,
        Modules\Accommodation\AccommodationModule::class,
        Modules\Housekeeping\HousekeepingModule::class,
        Modules\Events\EventsModule::class,
        Modules\Ticketing\TicketingModule::class,
        Modules\Catering\CateringModule::class,
        Modules\Finance\FinanceModule::class,
        Modules\Payments\PaymentsModule::class,
        Modules\Operations\OperationsModule::class,
        Modules\Documents\DocumentsModule::class,
        Modules\Notifications\NotificationsModule::class,
        Modules\Reporting\ReportingModule::class,
        Modules\Marketplace\MarketplaceModule::class,
    ];

    /** HS256 signing secret (>= 32 chars). Set indawo.jwtSecret in .env. */
    public string $jwtSecret = '';

    public string $jwtIssuer = 'indawo';

    /**
     * Key for signing ticket QR payloads and customer portal links. Set
     * indawo.signingSecret (>= 32 chars) in .env; when empty a key is derived
     * from jwtSecret so rotating the JWT secret also invalidates QR codes.
     */
    public string $signingSecret = '';

    /** Access token lifetime in seconds. */
    public int $accessTokenTtl = 900;

    /** Refresh token lifetime in seconds (30 days). */
    public int $refreshTokenTtl = 2592000;

    /** Public URL of the Angular app, used in emailed links. */
    public string $frontendUrl = 'http://localhost:4200';

    /**
     * Custom domains: the hostname organisations point their CNAME at
     * (indawo.customDomainTarget), the platform's own hostnames that can never
     * be claimed, and how many domains one organisation may add.
     */
    public string $customDomainTarget = '';

    /** Comma-separated platform hostnames / parent domains that tenants cannot claim. */
    public string $platformDomains = 'localhost';

    public int $maxCustomDomains = 5;

    /**
     * Google OAuth web client ID for optional customer "Sign in with Google"
     * in the portal (indawo.googleClientId). Empty disables it everywhere.
     * Add every SPA origin (and verified custom domains) as an authorised
     * JavaScript origin in Google Cloud Console.
     */
    public string $googleClientId = '';

    /** Customer portal session lifetime in seconds. */
    public int $customerSessionTtl = 7200;

    /** Comma-separated list of allowed CORS origins (frontend URLs). */
    public string $corsAllowedOrigins = 'http://localhost:4200';

    /**
     * Rate limit buckets: [requests, per seconds]. 0 requests disables.
     *
     * @var array<string, array{int, int}>
     */
    public array $rateLimits = [
        'auth'   => [10, MINUTE],
        'public' => [60, MINUTE],
        'api'    => [300, MINUTE],
    ];

    /** Max upload size for logos/branding images in KB. */
    public int $maxBrandingUploadKb = 2048;

    /**
     * System role templates seeded into every new organisation. Grants are
     * permission keys (with "*" / "prefix.*" wildcards) — never role names.
     *
     * @var array<string, array{name:string, description:string, permissions:list<string>}>
     */
    public array $roleTemplates = [
        'organisation_admin' => [
            'name'        => 'Organisation Admin',
            'description' => 'Full access to everything the organisation has enabled.',
            'permissions' => ['*'],
        ],
        'branch_manager' => [
            'name'        => 'Branch Manager',
            'description' => 'Runs day-to-day operations for assigned branches.',
            'permissions' => [
                'dashboard.view', 'organisation.view', 'branch.view', 'branch.update', 'user.view',
                'customer.*', 'resource.*', 'booking.*', 'calendar.view', 'accommodation.*', 'housekeeping.*',
                'event.*', 'catering.*', 'operations.*', 'report.view',
            ],
        ],
        'booking_officer' => [
            'name'        => 'Booking Officer',
            'description' => 'Creates and manages bookings and quotations.',
            'permissions' => [
                'dashboard.view', 'customer.view', 'customer.create', 'customer.update', 'resource.view',
                'booking.view', 'booking.create', 'booking.update', 'booking.cancel', 'calendar.view',
                'finance.quotation.manage',
            ],
        ],
        'receptionist' => [
            'name'        => 'Receptionist',
            'description' => 'Front desk: walk-ins, check-in and check-out.',
            'permissions' => [
                'dashboard.view', 'customer.view', 'customer.create', 'booking.view', 'booking.create',
                'booking.checkin', 'calendar.view', 'accommodation.view', 'accommodation.checkin', 'housekeeping.view',
                'payment.record',
            ],
        ],
        'event_manager' => [
            'name'        => 'Event Manager',
            'description' => 'Plans events, programmes and ticketing.',
            'permissions' => ['dashboard.view', 'event.*', 'ticket.view', 'ticket.manage', 'booking.view', 'customer.view', 'calendar.view'],
        ],
        'kitchen_manager' => [
            'name'        => 'Kitchen Manager',
            'description' => 'Menus, catering orders and the kitchen schedule.',
            'permissions' => ['dashboard.view', 'catering.*'],
        ],
        'finance_officer' => [
            'name'        => 'Finance Officer',
            'description' => 'Invoices, payments, refunds and financial reports.',
            'permissions' => ['dashboard.view', 'finance.*', 'payment.*', 'customer.view', 'booking.view', 'report.view', 'report.export'],
        ],
        'facilities_manager' => [
            'name'        => 'Facilities Manager',
            'description' => 'Resources, maintenance, housekeeping and operational tasks.',
            'permissions' => ['dashboard.view', 'resource.*', 'housekeeping.*', 'operations.*', 'calendar.view'],
        ],
        'housekeeper' => [
            'name'        => 'Housekeeper',
            'description' => 'Works assigned room-cleaning tasks and reports room issues.',
            'permissions' => [
                'dashboard.view', 'housekeeping.view', 'housekeeping.tasks.view',
                'housekeeping.tasks.start', 'housekeeping.tasks.complete',
            ],
        ],
        'housekeeping_supervisor' => [
            'name'        => 'Housekeeping Supervisor',
            'description' => 'Plans, assigns and inspects room-cleaning work.',
            'permissions' => ['dashboard.view', 'housekeeping.*'],
        ],
        'ticket_scanner' => [
            'name'        => 'Ticket Scanner',
            'description' => 'Scans and validates tickets at the door.',
            'permissions' => ['ticket.scan'],
        ],
        'staff' => [
            'name'        => 'Staff',
            'description' => 'Basic access to the dashboard and assigned tasks.',
            'permissions' => ['dashboard.view', 'operations.task.view', 'operations.task.work'],
        ],
    ];

    public function signingKey(string $purpose): string
    {
        $base = strlen($this->signingSecret) >= 32 ? $this->signingSecret : $this->jwtSecret;
        if (strlen($base) < 32) {
            throw new \RuntimeException('Set indawo.signingSecret or indawo.jwtSecret (>= 32 chars) in .env.');
        }

        return hash_hmac('sha256', $purpose, $base, true);
    }

    /** @return list<string> */
    public function allowedOrigins(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->corsAllowedOrigins))));
    }

    /** @return list<string> lower-case platform hostnames, including the frontend's own host */
    public function platformHosts(): array
    {
        $hosts = array_map(static fn ($h) => strtolower(trim($h)), explode(',', $this->platformDomains));
        foreach ([$this->frontendUrl, ...$this->allowedOrigins()] as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            if (is_string($host)) {
                $hosts[] = strtolower($host);
            }
        }

        return array_values(array_unique(array_filter($hosts)));
    }
}
