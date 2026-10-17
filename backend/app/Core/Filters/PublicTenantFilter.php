<?php

namespace App\Core\Filters;

use App\Core\Exceptions\NotFoundException;
use App\Models\TenantModel;
use App\Modules\Marketplace\Models\MarketplaceProfileModel;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Resolves the tenant for public (unauthenticated) routes from the
 * organisation slug: /api/v1/public/{slug}/...
 * Only operational organisations are publicly visible.
 */
final class PublicTenantFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $segments = $request->getUri()->getSegments();
        $index    = array_search('public', $segments, true);
        $slug     = $index === false ? null : ($segments[$index + 1] ?? null);

        $tenant = $slug ? (new TenantModel())->findBySlug($slug) : null;
        // A suspended organisation may keep a read-only public page (platform
        // setting); it can never accept new bookings, orders or payments.
        $readOnlySuspended = $tenant !== null && $tenant['status'] === 'suspended' && strtoupper($request->getMethod()) === 'GET'
            && (bool) (new \App\Models\PlatformSettingModel())->get('suspended_public_profile');
        if ($tenant === null || (! in_array($tenant['status'], TenantModel::OPERATIONAL_STATUSES, true) && ! $readOnlySuspended)) {
            throw new NotFoundException('Organisation not found.');
        }

        service('tenantContext')->setPublicTenant($tenant);

        // A direct public storefront is independent from marketplace search,
        // but an organisation can explicitly take the whole storefront dark.
        $profile = (new MarketplaceProfileModel())->first();
        if ($profile !== null && ! (bool) $profile['public_profile_enabled']) {
            service('tenantContext')->reset();
            throw new NotFoundException('Organisation not found.');
        }
    }
}
