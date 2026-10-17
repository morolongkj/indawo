<?php

namespace Tests\Concurrency;

use App\Modules\Ticketing\Services\TicketCodec;
use Tests\Support\Fixtures;
use Tests\Support\TestCase;

/**
 * Real InnoDB concurrency: parallel PHP processes race against a MySQL test
 * database. SQLite serialises writers, so these guarantees can only be
 * proven here. Run with `composer test:mysql` (see docs/deployment.md).
 *
 * @group mysql
 */
final class MysqlConcurrencyTest extends TestCase
{
    use Fixtures;

    private const WORKERS = 6;

    protected function setUp(): void
    {
        if (getenv('INDAWO_MYSQL_TESTS') !== '1' || db_connect('tests')->DBDriver !== 'MySQLi') {
            $this->markTestSkipped('Set INDAWO_MYSQL_TESTS=1 and database.tests.* to a MySQL test database.');
        }
        parent::setUp();
    }

    public function testOnlyOneConcurrentRequestGetsTheLastRoom(): void
    {
        $t = $this->createTenant('Race Lodge');
        $resource = $this->makeResource($t, 'hourly', 100);
        $customer = $this->makeCustomer($t);
        $day = date('Y-m-d', strtotime('+30 days'));
        $results = $this->race('book', $t, ['resource_id' => $resource['id'], 'customer_id' => $customer['id'], 'start' => "{$day} 10:00:00", 'end' => "{$day} 12:00:00"]);

        $this->assertCount(1, array_filter($results, static fn ($r) => $r['ok']), json_encode($results));
        $this->assertCount(self::WORKERS - 1, array_filter($results, static fn ($r) => ($r['code'] ?? '') === 'BOOKING_UNAVAILABLE'), json_encode($results));
        $this->assertSame(1, db_connect()->table('bookings')->where('status', 'pending')->countAllResults());
    }

    public function testATicketCanOnlyBeCheckedInOnceAcrossScanners(): void
    {
        $t = $this->createTenant('Race Events');
        $start = date('Y-m-d', strtotime('+20 days'));
        $event = $this->expect($this->api('post', 'events', $t['token'], ['name' => 'Race Gala', 'event_type' => 'party', 'starts_at' => "{$start} 18:00", 'ends_at' => "{$start} 23:00"]), 201)['data'];
        $type = $this->expect($this->api('post', "events/{$event['id']}/ticket-types", $t['token'], ['name' => 'Free', 'price' => 0, 'capacity' => 10]), 201)['data'];
        $this->expect($this->api('post', "events/{$event['id']}/open-registration", $t['token']), 200);
        $customer = $this->makeCustomer($t, 'Scanner Guest');
        $order = $this->expect($this->api('post', 'ticket-orders', $t['token'], ['event_id' => $event['id'], 'customer_id' => $customer['id'], 'items' => [['ticket_type_id' => $type['id'], 'quantity' => 1]]]), 201)['data'];
        $code = db_connect()->table('tickets')->where('id', $order['tickets'][0]['id'])->get()->getRowArray()['code'];

        $results = $this->race('scan', $t, ['event_id' => $event['id'], 'payload' => TicketCodec::payload($t['tenant']['id'], $code)]);
        $outcomes = array_count_values(array_column($results, 'result'));
        $this->assertSame(1, $outcomes['valid'] ?? 0, json_encode($results));
        $this->assertSame(self::WORKERS - 1, $outcomes['already_used'] ?? 0);
    }

    public function testConcurrentPaymentsNeverOverAllocateAnInvoice(): void
    {
        $t = $this->createTenant('Race Finance');
        $customer = $this->makeCustomer($t);
        $draft = $this->expect($this->api('post', 'finance/invoices', $t['token'], ['customer_id' => $customer['id'], 'items' => [['description' => 'Hall', 'quantity' => 1, 'unit_price' => 1000]]]), 201)['data'];
        $invoice = $this->expect($this->api('post', "finance/invoices/{$draft['id']}/issue", $t['token']), 200)['data'];

        $results = $this->race('pay', $t, ['invoice_id' => $invoice['id'], 'amount' => 400]);
        $allocated = array_sum(array_column(array_filter($results, static fn ($r) => $r['ok']), 'allocated'));
        $this->assertEqualsWithDelta(1000.0, $allocated, 0.001, json_encode($results));
        $row = db_connect()->table('invoices')->where('id', $invoice['id'])->get()->getRowArray();
        $this->assertSame('paid', $row['status']);
        $this->assertEqualsWithDelta(1000.0, (float) $row['amount_paid'], 0.001);
    }

    public function testDocumentNumbersAreUniqueAndGaplessUnderContention(): void
    {
        $t = $this->createTenant('Race Numbers');
        $results = $this->race('number', $t, ['count' => 10]);
        $numbers = array_merge(...array_column($results, 'numbers'));
        $this->assertCount(self::WORKERS * 10, $numbers, json_encode($results));
        $this->assertCount(count($numbers), array_unique($numbers));
        sort($numbers);
        $this->assertSame(sprintf('RACE-%s-%04d', date('Y'), self::WORKERS * 10), end($numbers));
    }

    public function testCommissionIsRecordedOncePerBooking(): void
    {
        $t = $this->createTenant('Race Market');
        $resource = $this->makeResource($t, 'hourly', 100);
        $customer = $this->makeCustomer($t);
        $booking = $this->makeBooking($t, $customer['id'], $resource['id'], 1, 9);
        $results = $this->race('commission', $t, ['booking_id' => $booking['id']]);
        $this->assertSame(1, db_connect()->table('marketplace_commissions')->where('source_id', $booking['id'])->countAllResults(), json_encode($results));
    }

    /** @return list<array> one decoded result per worker */
    private function race(string $action, array $tenant, array $args): array
    {
        $args = [...$args, 'tenant_id' => $tenant['tenant']['id'], 'user_id' => $tenant['admin']['id'], 'start_at' => microtime(true) + 1.5];
        $script = SUPPORTPATH . 'concurrency/worker.php';
        $processes = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            // Workers must sign/verify with the same secrets as this process (not .env).
            $db = config(\Config\Database::class)->tests;
            $env = [...getenv(), 'indawo.jwtSecret' => config(\Config\Indawo::class)->jwtSecret, 'indawo.signingSecret' => config(\Config\Indawo::class)->signingSecret];
            foreach (['DBDriver', 'hostname', 'database', 'username', 'password', 'port', 'charset', 'DBCollat'] as $key) {
                $env['database.tests.' . $key] = (string) $db[$key];
            }
            $processes[] = proc_open([PHP_BINARY, $script, $action, json_encode($args)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], null, $env);
        }
        $results = [];
        foreach ($processes as $i => $process) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            proc_close($process);
            $lines = array_filter(explode("\n", trim((string) $out)));
            $results[] = json_decode((string) end($lines), true) ?? ['ok' => false, 'code' => 'NO_OUTPUT', 'stderr' => mb_substr($out . $err, 0, 500)];
        }

        return $results;
    }
}
