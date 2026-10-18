<?php

namespace Tests\Feature;

use App\Modules\Ticketing\Services\TicketCodec;
use App\Modules\Ticketing\Services\TicketOrderService;
use Tests\Support\Fixtures;
use Tests\Support\TestCase;

final class EventsTicketingTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private string $slug;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('Events Centre');
        $this->slug = $this->tenant['tenant']['slug'];
    }

    public function testEventLifecycleProgrammeAndPublicVisibility(): void
    {
        $event = $this->createEvent(['name' => 'Leadership Conference 2026']);
        $this->assertSame('draft', $event['status']);
        $this->assertSame('leadership-conference-2026', $event['slug']);
        $this->assertApiError($this->api('get', "public/{$this->slug}/events/{$event['slug']}"), 404);

        $speaker = $this->expect($this->api('post', "events/{$event['id']}/speakers", $this->tenant['token'], ['name' => 'Dr. Palesa Mokoena', 'title' => 'Keynote']), 200)['data'];
        $track = $this->expect($this->api('post', "events/{$event['id']}/tracks", $this->tenant['token'], ['name' => 'Main stage', 'color' => '#1f3a5f']), 200)['data'];
        $day = substr($event['starts_at'], 0, 10);
        $this->expect($this->api('post', "events/{$event['id']}/sessions", $this->tenant['token'], [
            'title' => 'Keynote', 'session_type' => 'keynote', 'starts_at' => "{$day} 09:30", 'ends_at' => "{$day} 10:30",
            'track_id' => $track['id'], 'speaker_ids' => [$speaker['id']], 'room' => 'Main Hall',
        ]), 200);
        $this->assertApiError($this->api('post', "events/{$event['id']}/sessions", $this->tenant['token'], [
            'title' => 'Too late', 'starts_at' => '2040-01-01 09:00', 'ends_at' => '2040-01-01 10:00',
        ]), 422);
        $this->assertApiError($this->api('post', "events/{$event['id']}/complete", $this->tenant['token']), 409, 'INVALID_EVENT_TRANSITION');

        $this->expect($this->api('post', "events/{$event['id']}/publish", $this->tenant['token']), 200);
        $public = $this->expect($this->api('get', "public/{$this->slug}/events/{$event['slug']}"), 200)['data'];
        $this->assertSame('Leadership Conference 2026', $public['name']);
        $this->assertSame('Keynote', $public['sessions'][0]['title']);
        $this->assertArrayNotHasKey('created_by', $public);
        $this->assertCount(1, $this->expect($this->api('get', "public/{$this->slug}/events"), 200)['data']);

        $private = $this->createEvent(['name' => 'Board retreat', 'visibility' => 'private']);
        $this->expect($this->api('post', "events/{$private['id']}/publish", $this->tenant['token']), 200);
        $this->assertCount(1, $this->expect($this->api('get', "public/{$this->slug}/events"), 200)['data']);
        $this->assertApiError($this->api('get', "public/{$this->slug}/events/{$private['slug']}"), 404);
    }

    public function testPublicPurchasePaymentIssuesSecureTicketsAndScansOnce(): void
    {
        [$event, $general] = $this->eventOnSale(250, 10);
        $order = $this->expect($this->api('post', "public/{$this->slug}/events/{$event['slug']}/orders", null, [
            'items' => [['ticket_type_id' => $general['id'], 'quantity' => 2, 'price' => 1]],
            'buyer' => ['name' => 'Thabo Buyer', 'email' => 'thabo@example.test', 'phone' => '+266 5800 0000'],
        ]), 201)['data'];
        $this->assertSame('reserved', $order['status']);
        $this->assertSame(500.0, (float) $order['total']);
        $this->assertStringContainsString('/portal?token=', $order['portal_url']);

        $orders = $this->expect($this->api('get', 'ticket-orders', $this->tenant['token']), 200)['data'];
        $invoiceId = $this->expect($this->api('get', "ticket-orders/{$orders[0]['id']}", $this->tenant['token']), 200)['data']['invoice_id'];
        $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoiceId, 'provider' => 'cash', 'amount' => 500]), 201);

        $paid = $this->expect($this->api('get', "ticket-orders/{$orders[0]['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame('paid', $paid['status']);
        $this->assertSame(['issued', 'issued'], array_column($paid['tickets'], 'status'));
        $this->assertArrayNotHasKey('code', $paid['tickets'][0]);
        $this->assertSame(2, (int) $this->expect($this->api('get', "events/{$event['id']}", $this->tenant['token']), 200)['data']['attendee_count']);

        // The holder sees a signed QR in the portal.
        $session = $this->portalSession($order['portal_url']);
        $tickets = $this->expect($this->api('get', 'portal/tickets', $session), 200)['data'];
        $this->assertCount(2, $tickets);
        $ticket = $this->expect($this->api('get', "portal/tickets/{$tickets[0]['id']}", $session), 200)['data'];
        $this->assertStringStartsWith('IDW1.', $ticket['qr_payload']);
        // PNG when PHP's GD extension is installed, SVG otherwise.
        $this->assertMatchesRegularExpression('#^data:image/(png|svg\+xml);base64,#', $ticket['qr_image']);

        $scan = fn (string $code, ?string $eventId = null) => $this->expect($this->api('post', 'events/' . ($eventId ?? $event['id']) . '/scan', $this->tenant['token'], ['code' => $code, 'gate' => 'Main door']), 200)['data'];
        $this->assertSame('valid', $scan($ticket['qr_payload'])['result']);
        $this->assertSame('already_used', $scan($ticket['qr_payload'])['result']);
        $tampered = substr($ticket['qr_payload'], 0, -1) . (str_ends_with($ticket['qr_payload'], 'A') ? 'B' : 'A');
        $this->assertSame('invalid', $scan($tampered)['result']);
        $other = $this->createEvent(['name' => 'Other event']);
        $this->assertSame('wrong_event', $scan($ticket['qr_payload'], $other['id'])['result']);
        $this->assertSame(1, $scan($ticket['qr_payload'])['stats']['checked_in']);
        $this->assertSame(5, db_connect()->table('ticket_checkins')->countAllResults());
    }

    public function testCapacityCannotBeOversoldAndSoldOutStatusFollowsInventory(): void
    {
        [$event, $general] = $this->eventOnSale(100, 2);
        $buy = fn (int $qty, string $email) => $this->api('post', "public/{$this->slug}/events/{$event['slug']}/orders", null, [
            'items' => [['ticket_type_id' => $general['id'], 'quantity' => $qty]], 'buyer' => ['name' => 'Buyer', 'email' => $email],
        ]);
        $first = $this->expect($buy(2, 'one@example.test'), 201)['data'];
        $this->assertApiError($buy(1, 'two@example.test'), 409, 'TICKETS_SOLD_OUT');
        $this->assertSame('sold_out', $this->eventStatus($event['id']));

        $orderId = $this->expect($this->api('get', 'ticket-orders', $this->tenant['token']), 200)['data'][0]['id'];
        $this->expect($this->api('post', "ticket-orders/{$orderId}/cancel", $this->tenant['token'], ['reason' => 'Customer changed plans']), 200);
        $this->assertSame('registration_open', $this->eventStatus($event['id']));
        $this->expect($buy(1, 'three@example.test'), 201);
        $this->assertSame('reserved', $first['status']);
    }

    public function testComplimentaryTicketsAreIssuedImmediatelyAndPublicCannotBuyThem(): void
    {
        [$event] = $this->eventOnSale(100, 50);
        $comp = $this->expect($this->api('post', "events/{$event['id']}/ticket-types", $this->tenant['token'], ['name' => 'Speaker pass', 'kind' => 'complimentary', 'price' => 999, 'capacity' => 5]), 201)['data'];
        $this->assertSame(0.0, (float) $comp['price']);
        $customer = $this->makeCustomer($this->tenant, 'Speaker Guest');
        $order = $this->expect($this->api('post', 'ticket-orders', $this->tenant['token'], [
            'event_id' => $event['id'], 'customer_id' => $customer['id'], 'items' => [['ticket_type_id' => $comp['id'], 'quantity' => 1]],
        ]), 201)['data'];
        $this->assertSame('paid', $order['status']);
        $this->assertNull($order['invoice_id']);
        $this->assertSame('issued', $order['tickets'][0]['status']);

        $this->assertApiError($this->api('post', "public/{$this->slug}/events/{$event['slug']}/orders", null, [
            'items' => [['ticket_type_id' => $comp['id'], 'quantity' => 1]], 'buyer' => ['name' => 'Sneaky', 'email' => 'sneaky@example.test'],
        ]), 409, 'TICKET_TYPE_UNAVAILABLE');
    }

    public function testBoxOfficeSaleWithPaymentThenRefundReversesEverything(): void
    {
        [$event, $general] = $this->eventOnSale(300, 10);
        $customer = $this->makeCustomer($this->tenant, 'Walk In');
        $order = $this->expect($this->api('post', 'ticket-orders', $this->tenant['token'], [
            'event_id' => $event['id'], 'customer_id' => $customer['id'], 'items' => [['ticket_type_id' => $general['id'], 'quantity' => 2]],
            'payment' => ['provider' => 'cash'],
        ]), 201)['data'];
        $this->assertSame('paid', $order['status']);
        $this->assertSame('paid', $order['invoice']['status']);

        $cancelled = $this->expect($this->api('post', "ticket-orders/{$order['id']}/cancel", $this->tenant['token'], ['reason' => 'Event date clash']), 200)['data'];
        $this->assertSame('refunded', $cancelled['status']);
        $this->assertSame(['refunded', 'refunded'], array_column($cancelled['tickets'], 'status'));
        $this->assertSame('refunded', $cancelled['invoice']['status']);
        $this->assertSame(0, (int) $this->expect($this->api('get', "events/{$event['id']}/ticket-types", $this->tenant['token']), 200)['data'][0]['sold_count']);
    }

    public function testExpiredReservationsReleaseInventoryAndCancelInvoice(): void
    {
        [$event, $general] = $this->eventOnSale(100, 3);
        $this->expect($this->api('post', "public/{$this->slug}/events/{$event['slug']}/orders", null, [
            'items' => [['ticket_type_id' => $general['id'], 'quantity' => 3]], 'buyer' => ['name' => 'Late Payer', 'email' => 'late@example.test'],
        ]), 201);
        db_connect()->table('ticket_orders')->update(['reserved_until' => date('Y-m-d H:i:s', strtotime('-1 minute'))]);

        $expired = service('tenantContext')->runAs($this->tenant['tenant'], static fn () => TicketOrderService::make()->expireDue());
        $this->assertSame(1, $expired);
        $this->assertSame('expired', db_connect()->table('ticket_orders')->get()->getRowArray()['status']);
        $this->assertSame('cancelled', db_connect()->table('invoices')->get()->getRowArray()['status']);
        $this->assertSame(0, (int) db_connect()->table('ticket_types')->get()->getRowArray()['sold_count']);
        $this->assertSame('registration_open', $this->eventStatus($event['id']));
    }

    public function testScannerRoleAndCrossTenantCodesAreRejected(): void
    {
        [$event, $general] = $this->eventOnSale(0, 5);
        $customer = $this->makeCustomer($this->tenant, 'Free Guest');
        $order = $this->expect($this->api('post', 'ticket-orders', $this->tenant['token'], [
            'event_id' => $event['id'], 'customer_id' => $customer['id'], 'items' => [['ticket_type_id' => $general['id'], 'quantity' => 1]],
        ]), 201)['data'];
        $scanner = $this->createUser($this->tenant['tenant'], 'ticket_scanner', 'door@events.test');
        $this->assertApiError($this->api('get', 'ticket-orders', $scanner['token']), 403);

        $code = db_connect()->table('tickets')->where('id', $order['tickets'][0]['id'])->get()->getRowArray()['code'];
        $other = $this->createTenant('Rival Venue');
        $foreignPayload = TicketCodec::payload($other['tenant']['id'], $code);
        $this->assertSame('invalid', $this->expect($this->api('post', "events/{$event['id']}/scan", $scanner['token'], ['code' => $foreignPayload]), 200)['data']['result']);
        $valid = TicketCodec::payload($this->tenant['tenant']['id'], $code);
        $this->assertSame('valid', $this->expect($this->api('post', "events/{$event['id']}/scan", $scanner['token'], ['code' => $valid]), 200)['data']['result']);

        // Modules: disabling ticketing hides scanning but keeps events.
        $this->api('post', 'modules/ticketing/disable', $this->tenant['token'])->assertStatus(200);
        $this->assertApiError($this->api('post', "events/{$event['id']}/scan", $this->tenant['token'], ['code' => $valid]), 403, 'MODULE_DISABLED');
        $this->expect($this->api('get', "events/{$event['id']}", $this->tenant['token']), 200);
    }

    private function createEvent(array $data): array
    {
        $start = date('Y-m-d', strtotime('+30 days'));
        $end = date('Y-m-d', strtotime('+32 days'));

        return $this->expect($this->api('post', 'events', $this->tenant['token'], [
            'event_type' => 'conference', 'starts_at' => "{$start} 08:00", 'ends_at' => "{$end} 17:00", 'venue_name' => 'Main Hall', 'city' => 'Maseru', ...$data,
        ]), 201)['data'];
    }

    /** @return array{0:array,1:array} event with registration open + one general ticket type */
    private function eventOnSale(float $price, int $capacity): array
    {
        $event = $this->createEvent(['name' => 'Conference ' . substr(uniqid(), -5)]);
        $type = $this->expect($this->api('post', "events/{$event['id']}/ticket-types", $this->tenant['token'], [
            'name' => 'General Admission', 'kind' => 'general', 'price' => $price, 'capacity' => $capacity, 'max_per_order' => 5,
        ]), 201)['data'];
        $event = $this->expect($this->api('post', "events/{$event['id']}/open-registration", $this->tenant['token']), 200)['data'];

        return [$event, $type];
    }

    private function eventStatus(string $id): string
    {
        return $this->expect($this->api('get', "events/{$id}", $this->tenant['token']), 200)['data']['status'];
    }

    private function portalSession(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $this->expect($this->api('post', "public/{$this->slug}/portal/session", null, ['token' => $query['token']]), 200)['data']['access_token'];
    }
}
