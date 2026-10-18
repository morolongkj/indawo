<?php

namespace Tests\Feature;

use App\Modules\Organisations\Services\DomainService;
use App\Modules\Organisations\Services\DomainVerifier;
use Config\Services;
use Tests\Support\TestCase;

final class CustomDomainsTest extends TestCase
{
    /** @var array<string, list<string>> */
    private array $txt = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        Services::injectMock('domainVerifier', new class ($test) extends DomainVerifier {
            public function __construct(private readonly CustomDomainsTest $test) {}
            public function txt(string $name): array { return $this->test->txtRecords($name); }
            public function cname(string $name): array { return []; }
        });
    }

    /** @return list<string> */
    public function txtRecords(string $name): array
    {
        return $this->txt[$name] ?? [];
    }

    public function testHostnamesAreNormalisedAndValidated(): void
    {
        $this->assertSame('bookings.mylodge.co.ls', DomainService::normalise(' https://Bookings.MyLodge.co.ls:443/path?x=1 '));
        $this->assertSame('example.com', DomainService::normalise('example.com.'));
        $this->assertNull(DomainService::normalise('localhost'));
        $this->assertNull(DomainService::normalise('-bad-.example.com'));
        $this->assertNull(DomainService::normalise('exa mple.com'));
        $this->assertNull(DomainService::normalise('192.168.1.10'));
    }

    public function testDomainIsVerifiedByTxtRecordAndThenResolvesPublicly(): void
    {
        $tenant = $this->createTenant('Domain Lodge');
        $domain = 'bookings.' . $tenant['tenant']['slug'] . '.test';
        $added = $this->expect($this->api('post', 'organisation/domains', $tenant['token'], ['domain' => 'https://' . strtoupper($domain) . '/']), 201)['data'];
        $this->assertSame($domain, $added['domain']);
        $this->assertSame('pending', $added['status']);
        $this->assertSame('_indawo-verify.' . $domain, $added['dns']['txt']['name']);

        $this->assertApiError($this->api('get', 'public/domains/resolve?host=' . $domain), 404);

        $failed = $this->expect($this->api('post', "organisation/domains/{$added['id']}/verify", $tenant['token']), 200)['data'];
        $this->assertSame('failed', $failed['status']);
        $this->assertStringContainsString('No TXT record', $failed['failure_reason']);

        $this->txt['_indawo-verify.' . $domain] = ['some-other=value', $added['dns']['txt']['value']];
        $verified = $this->expect($this->api('post', "organisation/domains/{$added['id']}/verify", $tenant['token']), 200)['data'];
        $this->assertSame('verified', $verified['status']);
        $this->assertTrue($verified['is_primary']);

        $resolved = $this->expect($this->api('get', 'public/domains/resolve?host=' . $domain), 200)['data'];
        $this->assertSame($tenant['tenant']['slug'], $resolved['slug']);
        $this->assertContains('https://' . $domain, \App\Modules\Organisations\Services\DomainResolver::verifiedOrigins());
    }

    public function testDomainsAreUniqueAndPlatformHostsAreReserved(): void
    {
        $a = $this->createTenant('Domain Owner A');
        $b = $this->createTenant('Domain Owner B');
        $domain = 'events.' . $a['tenant']['slug'] . '.test';
        $this->expect($this->api('post', 'organisation/domains', $a['token'], ['domain' => $domain]), 201);

        $this->assertApiError($this->api('post', 'organisation/domains', $b['token'], ['domain' => $domain]), 409, 'DOMAIN_TAKEN');
        $this->assertApiError($this->api('post', 'organisation/domains', $b['token'], ['domain' => 'not a domain']), 422);
        $host = parse_url(config(\Config\Indawo::class)->frontendUrl, PHP_URL_HOST);
        if (substr_count((string) $host, '.') >= 1) {
            $this->assertApiError($this->api('post', 'organisation/domains', $b['token'], ['domain' => 'shop.' . $host]), 422);
        }
    }

    public function testPrimaryDomainFailoverAndTenantIsolation(): void
    {
        $tenant = $this->createTenant('Domain Primary');
        $other = $this->createTenant('Domain Outsider');
        $ids = [];
        foreach (['one', 'two'] as $label) {
            $domain = "{$label}." . $tenant['tenant']['slug'] . '.test';
            $row = $this->expect($this->api('post', 'organisation/domains', $tenant['token'], ['domain' => $domain]), 201)['data'];
            $this->txt['_indawo-verify.' . $domain] = [$row['dns']['txt']['value']];
            $this->expect($this->api('post', "organisation/domains/{$row['id']}/verify", $tenant['token']), 200);
            $ids[] = $row['id'];
        }

        $list = $this->expect($this->api('post', "organisation/domains/{$ids[1]}/primary", $tenant['token']), 200)['data'];
        $this->assertSame($ids[1], $list['domains'][0]['id']);
        $this->assertTrue($list['domains'][0]['is_primary']);
        $this->assertFalse($list['domains'][1]['is_primary']);

        $this->assertApiError($this->api('delete', "organisation/domains/{$ids[1]}", $other['token']), 404);
        $this->assertApiError($this->api('post', "organisation/domains/{$ids[0]}/verify", $other['token']), 404);

        $this->expect($this->api('delete', "organisation/domains/{$ids[1]}", $tenant['token']), 200);
        $after = $this->expect($this->api('get', 'organisation/domains', $tenant['token']), 200)['data'];
        $this->assertCount(1, $after['domains']);
        $this->assertTrue($after['domains'][0]['is_primary']);
    }

    public function testFeatureFlagGatesNewDomains(): void
    {
        $tenant = $this->createTenant('Domain Gated');
        service('featureService')->set($tenant['tenant']['id'], 'custom_domains', false);

        $this->assertApiError($this->api('post', 'organisation/domains', $tenant['token'], ['domain' => 'gated.example.test']), 403, 'FEATURE_DISABLED');
    }
}
