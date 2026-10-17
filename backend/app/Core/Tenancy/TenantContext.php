<?php

namespace App\Core\Tenancy;

use App\Core\Exceptions\UnauthorizedException;

/**
 * Request-scoped holder of "who is calling and on behalf of which tenant".
 *
 * Populated once by the auth filter (or explicitly by trusted system code
 * such as provisioning/seeders via runAs()). Tenant-scoped models read the
 * tenant id from here, so application code never passes tenant ids around.
 */
final class TenantContext
{
    public const ACTOR_USER     = 'user';
    public const ACTOR_PLATFORM = 'platform';
    public const ACTOR_SYSTEM   = 'system';
    public const ACTOR_PUBLIC   = 'public';
    public const ACTOR_CUSTOMER = 'customer';

    private ?array $tenant = null;
    private ?array $user = null;
    private ?array $customer = null;

    /** Customer portal scope: null = everything the customer owns, or ['type' => 'booking', 'id' => ...]. */
    private ?array $customerScope = null;
    private ?string $actorType = null;

    /** @var list<string>|null null = access to all branches */
    private ?array $branchIds = null;

    public function setTenantUser(array $tenant, array $user, ?array $branchIds): void
    {
        $this->tenant    = $tenant;
        $this->user      = $user;
        $this->actorType = self::ACTOR_USER;
        $this->branchIds = $branchIds;
    }

    /** Anonymous visitor of an organisation's public pages. */
    public function setPublicTenant(array $tenant): void
    {
        $this->tenant    = $tenant;
        $this->user      = null;
        $this->actorType = self::ACTOR_PUBLIC;
        $this->branchIds = null;
    }

    /** A customer signed in to the self-service portal of one organisation. */
    public function setCustomer(array $tenant, array $customer, ?array $scope): void
    {
        $this->tenant        = $tenant;
        $this->user          = null;
        $this->customer      = $customer;
        $this->customerScope = $scope;
        $this->actorType     = self::ACTOR_CUSTOMER;
        $this->branchIds     = null;
    }

    public function customer(): ?array
    {
        return $this->customer;
    }

    public function customerScope(): ?array
    {
        return $this->customerScope;
    }

    public function setPlatformAdmin(array $admin): void
    {
        $this->tenant    = null;
        $this->user      = $admin;
        $this->actorType = self::ACTOR_PLATFORM;
        $this->branchIds = null;
    }

    /**
     * Run a callback as trusted system code inside a specific tenant. Used by
     * provisioning, seeders, CLI jobs and platform-admin operations. The
     * previous context is always restored.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function runAs(array $tenant, callable $callback, ?array $user = null): mixed
    {
        $previous = [$this->tenant, $this->user, $this->actorType, $this->branchIds];

        $this->tenant    = $tenant;
        $this->branchIds = null;
        if ($user !== null) {
            $this->user = $user;
        }
        if ($this->actorType === null) {
            $this->actorType = self::ACTOR_SYSTEM;
        }

        try {
            return $callback();
        } finally {
            [$this->tenant, $this->user, $this->actorType, $this->branchIds] = $previous;
        }
    }

    public function reset(): void
    {
        $this->tenant = $this->user = $this->actorType = $this->branchIds = $this->customer = $this->customerScope = null;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function tenantId(): ?string
    {
        return $this->tenant['id'] ?? null;
    }

    public function requireTenantId(): string
    {
        return $this->tenantId() ?? throw new UnauthorizedException('No tenant context.');
    }

    public function tenant(): ?array
    {
        return $this->tenant;
    }

    public function user(): ?array
    {
        return $this->user;
    }

    public function userId(): ?string
    {
        return $this->user['id'] ?? null;
    }

    public function actorType(): ?string
    {
        return $this->actorType;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->actorType === self::ACTOR_PLATFORM;
    }

    public function isTenantUser(): bool
    {
        return $this->actorType === self::ACTOR_USER;
    }

    /**
     * @return list<string>|null null means unrestricted (all branches)
     */
    public function branchIds(): ?array
    {
        return $this->branchIds;
    }

    public function canAccessBranch(?string $branchId): bool
    {
        return $branchId === null || $this->branchIds === null || in_array($branchId, $this->branchIds, true);
    }
}
