<?php

namespace App\Modules\Organisations\Services;

use App\Models\TenantModel;

/**
 * Host → organisation lookups for custom domains. Cached briefly because the
 * CORS check runs on every request; DomainService clears the cache whenever
 * a domain is verified, made primary or removed.
 */
final class DomainResolver
{
    private const TTL = 300;
    private const ORIGINS_KEY = 'indawo_domain_origins';

    /** @return array{slug:string, name:string, domain:string}|null for a verified domain of an operational organisation */
    public static function resolve(string $host): ?array
    {
        $host = DomainService::normalise($host);
        if ($host === null) {
            return null;
        }
        $key = 'indawo_domain_' . md5($host);
        $cached = cache($key);
        if (is_array($cached)) {
            return $cached['found'] ? $cached['tenant'] : null;
        }
        $row = db_connect()->table('tenant_domains d')
            ->select('t.slug, t.name, t.status, d.domain')
            ->join('tenants t', 't.id = d.tenant_id')
            ->where('d.domain', $host)->where('d.status', 'verified')->where('t.deleted_at', null)
            ->get()->getRowArray();
        $tenant = $row !== null && in_array($row['status'], TenantModel::OPERATIONAL_STATUSES, true)
            ? ['slug' => $row['slug'], 'name' => $row['name'], 'domain' => $row['domain']]
            : null;
        cache()->save($key, ['found' => $tenant !== null, 'tenant' => $tenant], self::TTL);

        return $tenant;
    }

    /** Primary verified domain of a tenant, if any. */
    public static function primaryFor(string $tenantId): ?string
    {
        $row = db_connect()->table('tenant_domains')->select('domain')
            ->where('tenant_id', $tenantId)->where('status', 'verified')->orderBy('is_primary', 'desc')->orderBy('verified_at')
            ->get(1)->getRowArray();

        return $row['domain'] ?? null;
    }

    /** https:// origins of every verified custom domain, for CORS. @return list<string> */
    public static function verifiedOrigins(): array
    {
        $cached = cache(self::ORIGINS_KEY);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $domains = array_column(db_connect()->table('tenant_domains')->select('domain')->where('status', 'verified')->get()->getResultArray(), 'domain');
        } catch (\Throwable) {
            return []; // e.g. before migrations have run
        }
        $origins = array_map(static fn ($d) => 'https://' . $d, $domains);
        cache()->save(self::ORIGINS_KEY, $origins, self::TTL);

        return $origins;
    }

    public static function forget(?string $domain = null): void
    {
        cache()->delete(self::ORIGINS_KEY);
        if ($domain !== null) {
            cache()->delete('indawo_domain_' . md5($domain));
        }
    }
}
