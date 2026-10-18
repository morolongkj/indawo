<?php

namespace App\Modules\Organisations\Services;

/** DNS lookups for domain verification (replaced with a fake in tests). */
class DomainVerifier
{
    /** @return list<string> TXT record values for $name */
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);

        return is_array($records) ? array_values(array_map(static fn ($r) => (string) ($r['txt'] ?? implode('', $r['entries'] ?? [])), $records)) : [];
    }

    /** @return list<string> CNAME targets for $name (lower case, no trailing dot) */
    public function cname(string $name): array
    {
        $records = @dns_get_record($name, DNS_CNAME);

        return is_array($records) ? array_values(array_map(static fn ($r) => rtrim(strtolower((string) ($r['target'] ?? '')), '.'), $records)) : [];
    }
}
