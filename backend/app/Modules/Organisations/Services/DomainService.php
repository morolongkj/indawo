<?php

namespace App\Modules\Organisations\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\LimitExceededException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Transaction;
use App\Core\Tenancy\TenantContext;
use App\Models\TenantDomainModel;
use Config\Indawo;

/**
 * Custom domains for an organisation's public pages and portal, e.g.
 * bookings.mylodge.co.ls. Ownership is proven with a DNS TXT record
 * (_indawo-verify.<domain> = indawo-verify=<token>); traffic arrives through
 * a CNAME to the platform target. Only verified domains resolve, are
 * allowed by CORS and appear in emailed links.
 */
final class DomainService
{
    public const TXT_PREFIX = '_indawo-verify.';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly DomainVerifier $verifier,
        private readonly Indawo $config,
    ) {
    }

    /** Lower-case ASCII hostname, or null when $input is not a valid hostname. */
    public static function normalise(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = preg_replace('#[/?\#].*$#', '', $host);
        $host = preg_replace('#:\d+$#', '', $host);
        $host = rtrim($host, '.');
        if ($host !== '' && preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: '';
        }
        $label = '(?!-)[a-z0-9-]{1,63}(?<!-)';
        if (strlen($host) > 253 || ! preg_match("/^(?:{$label}\\.)+[a-z][a-z0-9-]{1,62}$/", $host)) {
            return null;
        }

        return $host;
    }

    public function list(): array
    {
        $rows = (new TenantDomainModel())->orderBy('is_primary', 'desc')->orderBy('created_at')->findAll();

        return [
            'domains' => array_map(fn ($row) => $this->present($row), $rows),
            'cname_target' => $this->config->customDomainTarget !== '' ? $this->config->customDomainTarget : null,
            'limit' => $this->config->maxCustomDomains,
        ];
    }

    public function add(string $input): array
    {
        $this->assertEnabled();
        $domain = self::normalise($input) ?? throw new ValidationException('Enter a valid domain such as bookings.example.com.', ['domain' => 'Invalid domain.']);
        foreach ($this->config->platformHosts() as $platform) {
            if ($domain === $platform || str_ends_with($domain, '.' . $platform)) {
                throw new ValidationException('Platform domains cannot be used as custom domains.', ['domain' => 'This domain belongs to the platform.']);
            }
        }
        if ((new TenantDomainModel())->countAllResults() >= $this->config->maxCustomDomains) {
            throw new LimitExceededException('You can add at most ' . $this->config->maxCustomDomains . ' custom domains.', [], 'DOMAIN_LIMIT');
        }
        // Domains are globally unique across organisations.
        if (db_connect()->table('tenant_domains')->where('domain', $domain)->countAllResults() > 0) {
            throw new ConflictException('This domain is already registered.', ['domain' => 'Already in use.'], 'DOMAIN_TAKEN');
        }

        $id = (new TenantDomainModel())->create([
            'domain' => $domain, 'is_primary' => 0, 'status' => 'pending', 'verification_token' => bin2hex(random_bytes(16)),
        ]);
        $this->audit->log('organisation.domain_added', 'tenant_domain', $id, null, ['domain' => $domain]);

        return $this->present($this->load($id));
    }

    /** Checks the TXT record now; the first verified domain becomes primary. */
    public function verify(string $id): array
    {
        $this->assertEnabled();
        $row = $this->load($id);
        $expected = 'indawo-verify=' . $row['verification_token'];
        $records = array_map('trim', $this->verifier->txt(self::TXT_PREFIX . $row['domain']));
        $now = date('Y-m-d H:i:s');

        if (in_array($expected, $records, true)) {
            Transaction::run(function () use ($row, $now): void {
                $hasPrimary = (new TenantDomainModel())->where('is_primary', 1)->where('status', 'verified')->countAllResults() > 0;
                (new TenantDomainModel())->update($row['id'], [
                    'status' => 'verified', 'verified_at' => $row['verified_at'] ?? $now, 'last_checked_at' => $now,
                    'failure_reason' => null, 'is_primary' => $hasPrimary ? (int) $row['is_primary'] : 1,
                ]);
            });
            DomainResolver::forget($row['domain']);
            $this->audit->log('organisation.domain_verified', 'tenant_domain', $id, ['status' => $row['status']], ['status' => 'verified', 'domain' => $row['domain']]);
        } else {
            $reason = $records === []
                ? 'No TXT record found at ' . self::TXT_PREFIX . $row['domain'] . '. DNS changes can take up to an hour.'
                : 'The TXT record at ' . self::TXT_PREFIX . $row['domain'] . ' does not contain the expected value.';
            (new TenantDomainModel())->update($row['id'], ['status' => $row['status'] === 'verified' ? 'verified' : 'failed', 'last_checked_at' => $now, 'failure_reason' => $reason]);
        }

        return $this->present($this->load($id));
    }

    public function makePrimary(string $id): array
    {
        $row = $this->load($id);
        if ($row['status'] !== 'verified') {
            throw new ConflictException('Verify the domain before making it primary.', [], 'DOMAIN_NOT_VERIFIED');
        }
        Transaction::run(function () use ($id): void {
            foreach ((new TenantDomainModel())->where('is_primary', 1)->findAll() as $current) {
                (new TenantDomainModel())->update($current['id'], ['is_primary' => 0]);
            }
            (new TenantDomainModel())->update($id, ['is_primary' => 1]);
        });
        $this->audit->log('organisation.domain_primary', 'tenant_domain', $id, null, ['domain' => $row['domain']]);

        return $this->list();
    }

    public function remove(string $id): void
    {
        $row = $this->load($id);
        Transaction::run(function () use ($row): void {
            (new TenantDomainModel())->delete($row['id']);
            if ((int) $row['is_primary'] === 1) {
                $next = (new TenantDomainModel())->where('status', 'verified')->orderBy('verified_at')->first();
                if ($next !== null) {
                    (new TenantDomainModel())->update($next['id'], ['is_primary' => 1]);
                }
            }
        });
        DomainResolver::forget($row['domain']);
        $this->audit->log('organisation.domain_removed', 'tenant_domain', $row['id'], ['domain' => $row['domain']]);
    }

    private function present(array $row): array
    {
        $cname = $this->config->customDomainTarget !== '' ? $this->config->customDomainTarget : null;
        $pointed = null;
        if ($cname !== null && $row['status'] === 'verified') {
            $pointed = in_array(strtolower($cname), $this->verifier->cname($row['domain']), true);
        }

        return [
            'id' => $row['id'],
            'domain' => $row['domain'],
            'status' => $row['status'],
            'is_primary' => (bool) $row['is_primary'],
            'verified_at' => $row['verified_at'],
            'last_checked_at' => $row['last_checked_at'],
            'failure_reason' => $row['failure_reason'],
            'url' => 'https://' . $row['domain'],
            'dns' => [
                'txt' => ['name' => self::TXT_PREFIX . $row['domain'], 'value' => 'indawo-verify=' . $row['verification_token']],
                'cname' => $cname !== null ? ['name' => $row['domain'], 'value' => $cname] : null,
            ],
            'cname_ok' => $pointed,
        ];
    }

    private function assertEnabled(): void
    {
        if (! service('featureService')->isEnabled('custom_domains', $this->context->requireTenantId())) {
            throw new ForbiddenException('Custom domains are not included in your plan.', [], 'FEATURE_DISABLED');
        }
    }

    private function load(string $id): array
    {
        return (new TenantDomainModel())->find($id) ?? throw new NotFoundException('Domain not found.');
    }
}
