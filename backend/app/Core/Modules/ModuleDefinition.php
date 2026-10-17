<?php

namespace App\Core\Modules;

use CodeIgniter\Router\RouteCollection;

/**
 * Every Indawo module ships one ModuleDefinition (its manifest). It is the
 * single place a module declares:
 *
 *  - identity, dependencies and maturity status
 *  - permissions it introduces
 *  - feature flags it owns
 *  - navigation entries
 *  - settings sections
 *  - default configuration
 *  - API routes (automatically wrapped in auth + tenant + module filters)
 *  - dashboard cards
 *
 * Modules are listed once in Config\Indawo::$modules.
 */
abstract class ModuleDefinition
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_PLANNED   = 'planned';

    abstract public function key(): string;

    abstract public function name(): string;

    public function description(): string
    {
        return '';
    }

    /** Core modules are always enabled for every tenant and cannot be disabled. */
    public function isCore(): bool
    {
        return false;
    }

    /** @return list<string> module keys this module requires */
    public function dependencies(): array
    {
        return [];
    }

    /** Code maturity: planned modules are catalogued but cannot be enabled. */
    public function status(): string
    {
        return self::STATUS_AVAILABLE;
    }

    public function icon(): string
    {
        return 'bi-grid';
    }

    public function sortOrder(): int
    {
        return 100;
    }

    /** @return array<string, string> permission key => description */
    public function permissions(): array
    {
        return [];
    }

    /** @return array<string, array{name:string, description?:string, default?:bool}> */
    public function features(): array
    {
        return [];
    }

    /**
     * @return list<array{key:string, label:string, icon:string, route:string, permission?:string, section?:string, order?:int}>
     */
    public function navigation(): array
    {
        return [];
    }

    /**
     * @return list<array{key:string, label:string, route:string, permission?:string, order?:int}>
     */
    public function settingsSections(): array
    {
        return [];
    }

    public function defaultConfiguration(): array
    {
        return [];
    }

    /**
     * Authenticated tenant routes, relative to /api/v1. The registry wraps
     * them with the auth, tenant and module:<key> filters, so a module cannot
     * forget its own activation check.
     */
    public function routes(RouteCollection $routes): void
    {
    }

    /**
     * Public (unauthenticated) routes, relative to /api/v1/public. Wrapped with
     * the publicTenant and module:<key> filters.
     */
    public function publicRoutes(RouteCollection $routes): void
    {
    }

    /**
     * Customer self-service routes, relative to /api/v1/portal. Wrapped with
     * the customer (portal session) and module:<key> filters.
     */
    public function portalRoutes(RouteCollection $routes): void
    {
    }

    /**
     * Dashboard cards. Each resolver runs inside the tenant context and only
     * when the module is enabled and the user holds the permission.
     *
     * @return list<array{key:string, label:string, icon:string, permission?:string, route?:string, resolve: callable(): (int|float|string)}>
     */
    public function dashboardCards(): array
    {
        return [];
    }

    /**
     * Usage counters for subscription limits owned by this module, e.g.
     * ['branches' => fn () => (new BranchModel())->countAllResults()].
     * Resolvers run inside the tenant's context.
     *
     * @return array<string, callable(): int>
     */
    public function usageCounters(): array
    {
        return [];
    }

    /**
     * Called once, inside the tenant's context, the first time the module is
     * enabled for a tenant. Seed per-tenant defaults here (idempotently).
     */
    public function onInstall(string $tenantId): void
    {
    }

    /**
     * Implementations this module contributes to other modules' extension
     * points, e.g. ['resources.occupancy' => [BookingOccupancyProvider::class]].
     * Only used while this module is enabled for the tenant.
     *
     * @return array<string, list<class-string|object>>
     */
    public function extensions(): array
    {
        return [];
    }

    public function toArray(): array
    {
        return [
            'module_key'   => $this->key(),
            'name'         => $this->name(),
            'description'  => $this->description(),
            'is_core'      => $this->isCore(),
            'dependencies' => $this->dependencies(),
            'status'       => $this->status(),
            'icon'         => $this->icon(),
            'sort_order'   => $this->sortOrder(),
        ];
    }
}
