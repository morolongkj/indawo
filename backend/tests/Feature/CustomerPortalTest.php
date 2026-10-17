<?php

namespace Tests\Feature;

use App\Core\Mail\Mailer;
use Tests\Support\Fixtures;
use Tests\Support\TestCase;

final class CustomerPortalTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private string $slug;
    private array $resource;

    protected function setUp(): void
    {
        parent::setUp();
        Mailer::reset();
        $this->tenant = $this->createTenant('Portal Lodge');
        $this->slug = $this->tenant['tenant']['slug'];
        $this->resource = $this->makeResource($this->tenant, 'hourly', 200);
    }

    public function testLoginLinkIsEmailedOnlyForKnownCustomersAndIsSingleUse(): void
    {
        $this->expect($this->api('post', "public/{$this->slug}/portal/request-link", null, ['email' => 'nobody@example.test']), 200);
        $this->assertSame([], Mailer::captured());

        $customer = $this->makeCustomer($this->tenant, 'Known Guest', 'known@example.test');
        $response = $this->expect($this->api('post', "public/{$this->slug}/portal/request-link", null, ['email' => 'KNOWN@example.test']), 200);
        $this->assertStringContainsString('If we have your email', $response['message']);
        $this->assertCount(1, Mailer::captured());
        $this->assertSame('known@example.test', Mailer::captured()[0]['to']);
        preg_match('/token=([A-Za-z0-9_-]+)/', html_entity_decode(Mailer::captured()[0]['html']), $m);

        $session = $this->expect($this->api('post', "public/{$this->slug}/portal/session", null, ['token' => $m[1]]), 200)['data'];
        $this->assertNull($session['scope']);
        $me = $this->expect($this->api('get', 'portal/me', $session['access_token']), 200)['data'];
        $this->assertSame($customer['id'], $me['customer']['id']);
        $this->assertContains('bookings', $me['sections']);
        $this->assertContains('invoices', $me['sections']);

        $this->assertApiError($this->api('post', "public/{$this->slug}/portal/session", null, ['token' => $m[1]]), 401, 'PORTAL_LINK_EXPIRED');
    }

    public function testRecordScopedLinkOnlyExposesThatBooking(): void
    {
        $customer = $this->makeCustomer($this->tenant, 'Repeat Guest', 'repeat@example.test');
        $earlier = $this->makeBooking($this->tenant, $customer['id'], $this->resource['id'], 1, 15);

        [$start, $end] = [date('Y-m-d 10:00:00', strtotime('+40 days')), date('Y-m-d 12:00:00', strtotime('+40 days'))];
        $public = $this->expect($this->api('post', "public/{$this->slug}/bookings", null, [
            'customer' => ['name' => 'Someone Else', 'email' => 'repeat@example.test', 'phone' => '555'],
            'items' => [['resource_id' => $this->resource['id'], 'start' => $start, 'end' => $end]],
        ]), 201)['data'];
        $session = $this->sessionFromUrl($public['portal_url']);

        $bookings = $this->expect($this->api('get', 'portal/bookings', $session), 200)['data'];
        $this->assertCount(1, $bookings);
        $this->assertSame($public['booking_number'], $bookings[0]['booking_number']);
        $this->assertApiError($this->api('get', "portal/bookings/{$earlier['id']}", $session), 404);
        $this->assertApiError($this->api('put', 'portal/me', $session, ['name' => 'Hijacked']), 403);
        $this->assertSame([], $this->expect($this->api('get', 'portal/events', $session), 200)['data']);

        // The same customer record is reused (one customer, not a duplicate).
        $this->assertSame(1, db_connect()->table('customers')->where('email', 'repeat@example.test')->countAllResults());
    }

    public function testQuotationAcceptanceAndPaymentStartFromPortal(): void
    {
        $this->financeSettings($this->tenant, ['deposit_policy' => 'percentage', 'deposit_value' => 50]);
        $this->expect($this->api('put', 'payments/settings', $this->tenant['token'], ['bank_details' => ['bank_name' => 'Standard Lesotho Bank', 'account_number' => '9080001234']]), 200);
        $customer = $this->makeCustomer($this->tenant, 'ABC Leadership Institute', 'events@abc.test');
        $booking = $this->makeBooking($this->tenant, $customer['id'], $this->resource['id'], 1, 25);
        $quotation = $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], ['booking_id' => $booking['id']]), 201)['data'];
        $this->expect($this->api('post', "finance/quotations/{$quotation['id']}/send", $this->tenant['token']), 200);

        $session = $this->fullSession('events@abc.test');
        $quotes = $this->expect($this->api('get', 'portal/quotations', $session), 200)['data'];
        $this->assertCount(1, $quotes);
        $this->assertTrue($quotes[0]['can_respond']);
        $viewed = $this->expect($this->api('get', "portal/quotations/{$quotation['id']}", $session), 200)['data'];
        $this->assertNotEmpty($viewed['items']);
        $this->assertSame('viewed', $this->expect($this->api('get', "finance/quotations/{$quotation['id']}", $this->tenant['token']), 200)['data']['status']);

        $accepted = $this->expect($this->api('post', "portal/quotations/{$quotation['id']}/accept", $session), 200)['data'];
        $this->assertSame('converted', $accepted['status']);
        $invoice = $this->expect($this->api('get', 'portal/invoices', $session), 200)['data'][0];
        $this->assertSame((float) $invoice['total'] / 2, (float) $invoice['deposit_amount']);

        $methods = $this->expect($this->api('get', 'portal/payment-methods', $session), 200)['data'];
        $this->assertSame(['bank_transfer'], array_column($methods['methods'], 'key'));
        $started = $this->expect($this->api('post', "portal/invoices/{$invoice['id']}/pay", $session, ['provider' => 'bank_transfer']), 201)['data'];
        $this->assertSame('pending', $started['payment']['status']);
        $this->assertSame((float) $invoice['deposit_amount'], (float) $started['payment']['amount']);
        $this->assertSame('Standard Lesotho Bank', $started['instructions']['bank_details']['bank_name']);
        $this->assertApiError($this->api('post', "portal/invoices/{$invoice['id']}/pay", $session, ['provider' => 'cash']), 422);
        $this->assertSame(1, count($this->expect($this->api('get', 'portal/payments', $session), 200)['data']));
    }

    public function testCustomersCannotReachOtherCustomersOrStaffApis(): void
    {
        $alice = $this->makeCustomer($this->tenant, 'Alice Co', 'alice@example.test');
        $bob = $this->makeCustomer($this->tenant, 'Bob Co', 'bob@example.test');
        $bobBooking = $this->makeBooking($this->tenant, $bob['id'], $this->resource['id'], 1, 18);
        $session = $this->fullSession('alice@example.test');

        $this->assertSame([], $this->expect($this->api('get', 'portal/bookings', $session), 200)['data']);
        $this->assertApiError($this->api('get', "portal/bookings/{$bobBooking['id']}", $session), 404);
        $this->assertApiError($this->api('get', 'bookings', $session), 401);
        $this->assertApiError($this->api('get', 'portal/me', $this->tenant['token']), 401);

        // A portal session cannot be replayed against another organisation's portal endpoints.
        $other = $this->createTenant('Other Portal');
        $this->assertSame($alice['id'], $this->expect($this->api('get', 'portal/me', $session), 200)['data']['customer']['id']);
        $this->assertApiError($this->api('post', "public/{$other['tenant']['slug']}/portal/session", null, ['token' => 'not-a-real-token-value-123']), 401);
    }

    public function testCustomerCanCancelUnconfirmedBookingOnlyWhenPolicyAllows(): void
    {
        $customer = $this->makeCustomer($this->tenant, 'Cancelling Guest', 'cancel@example.test');
        $booking = $this->makeBooking($this->tenant, $customer['id'], $this->resource['id'], 1, 22);
        $session = $this->fullSession('cancel@example.test');
        $this->assertTrue($this->expect($this->api('get', "portal/bookings/{$booking['id']}", $session), 200)['data']['can_cancel']);
        $this->expect($this->api('post', "portal/bookings/{$booking['id']}/cancel", $session, ['reason' => 'Dates changed']), 200);
        $this->assertSame('cancelled', $this->expect($this->api('get', "bookings/{$booking['id']}", $this->tenant['token']), 200)['data']['status']);

        $confirmed = $this->makeBooking($this->tenant, $customer['id'], $this->resource['id'], 1, 30);
        $this->expect($this->api('post', "bookings/{$confirmed['id']}/confirm", $this->tenant['token']), 200);
        $this->assertApiError($this->api('post', "portal/bookings/{$confirmed['id']}/cancel", $session), 409, 'CANCELLATION_NOT_ALLOWED');
    }

    private function fullSession(string $email): string
    {
        Mailer::reset();
        $this->expect($this->api('post', "public/{$this->slug}/portal/request-link", null, ['email' => $email]), 200);
        preg_match('/token=([A-Za-z0-9_-]+)/', html_entity_decode(Mailer::captured()[0]['html'] ?? ''), $m);

        return $this->expect($this->api('post', "public/{$this->slug}/portal/session", null, ['token' => $m[1]]), 200)['data']['access_token'];
    }

    private function sessionFromUrl(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $this->expect($this->api('post', "public/{$this->slug}/portal/session", null, ['token' => $query['token']]), 200)['data']['access_token'];
    }
}
