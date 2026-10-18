<?php

namespace Config;

use App\Auth\Services\AuthService;
use App\Auth\Services\SessionService;
use App\Auth\Services\TokenService;
use App\Core\Audit\AuditService;
use App\Core\Auth\JwtService;
use App\Core\Auth\PermissionService;
use App\Core\Features\FeatureService;
use App\Core\Modules\ModuleRegistry;
use App\Core\Modules\ModuleService;
use App\Core\Modules\NavigationService;
use App\Core\Storage\StorageManager;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use CodeIgniter\Config\BaseService;

/**
 * Kernel service container. All kernel services are shared (one instance per
 * request) so TenantContext and the per-request caches are consistent.
 */
class Services extends BaseService
{
    public static function tenantContext(bool $getShared = true): TenantContext
    {
        return $getShared ? static::getSharedInstance('tenantContext') : new TenantContext();
    }

    public static function moduleRegistry(bool $getShared = true): ModuleRegistry
    {
        return $getShared ? static::getSharedInstance('moduleRegistry') : ModuleRegistry::fromConfig();
    }

    public static function audit(bool $getShared = true): AuditService
    {
        return $getShared ? static::getSharedInstance('audit') : new AuditService(static::tenantContext());
    }

    public static function subscriptionService(bool $getShared = true): SubscriptionService
    {
        return $getShared
            ? static::getSharedInstance('subscriptionService')
            : new SubscriptionService(static::moduleRegistry(), static::tenantContext(), static::audit());
    }

    public static function moduleService(bool $getShared = true): ModuleService
    {
        return $getShared
            ? static::getSharedInstance('moduleService')
            : new ModuleService(static::moduleRegistry(), static::subscriptionService(), static::tenantContext(), static::audit());
    }

    public static function featureService(bool $getShared = true): FeatureService
    {
        return $getShared
            ? static::getSharedInstance('featureService')
            : new FeatureService(static::moduleService(), static::subscriptionService(), static::tenantContext(), static::audit());
    }

    public static function permissionService(bool $getShared = true): PermissionService
    {
        return $getShared
            ? static::getSharedInstance('permissionService')
            : new PermissionService(static::tenantContext(), static::moduleService());
    }

    public static function navigationService(bool $getShared = true): NavigationService
    {
        return $getShared
            ? static::getSharedInstance('navigationService')
            : new NavigationService(static::moduleService(), static::permissionService());
    }

    public static function jwt(bool $getShared = true): JwtService
    {
        return $getShared ? static::getSharedInstance('jwt') : new JwtService(config(Indawo::class));
    }

    public static function tokenService(bool $getShared = true): TokenService
    {
        return $getShared ? static::getSharedInstance('tokenService') : new TokenService(static::jwt(), config(Indawo::class));
    }

    public static function authService(bool $getShared = true): AuthService
    {
        return $getShared
            ? static::getSharedInstance('authService')
            : new AuthService(static::tokenService(), static::audit(), static::tenantContext());
    }

    public static function sessionService(bool $getShared = true): SessionService
    {
        return $getShared
            ? static::getSharedInstance('sessionService')
            : new SessionService(
                static::tenantContext(),
                static::moduleService(),
                static::permissionService(),
                static::featureService(),
                static::subscriptionService(),
                static::navigationService(),
            );
    }

    /** DNS lookups for custom domain verification. */
    public static function domainVerifier(bool $getShared = true): \App\Modules\Organisations\Services\DomainVerifier
    {
        return $getShared ? static::getSharedInstance('domainVerifier') : new \App\Modules\Organisations\Services\DomainVerifier();
    }

    /** Verifies Google ID tokens for customer portal sign-in. */
    public static function googleTokenVerifier(bool $getShared = true): \App\Modules\Portal\Services\GoogleIdTokenVerifier
    {
        return $getShared ? static::getSharedInstance('googleTokenVerifier') : new \App\Modules\Portal\Services\GoogleIdTokenVerifier(config(Indawo::class)->googleClientId);
    }

    /** File storage disks (local disk or S3-compatible object storage). */
    public static function storage(bool $getShared = true): StorageManager
    {
        return $getShared ? static::getSharedInstance('storage') : new StorageManager(config(Storage::class));
    }
}
