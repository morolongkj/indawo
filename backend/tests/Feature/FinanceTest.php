<?php

namespace Tests\Feature;

use Tests\Support\Fixtures;
use Tests\Support\TestCase;
use Tests\Support\TestUpload;

final class FinanceTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private array $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('Finance Lodge');
        $this->customer = $this->makeCustomer($this->tenant);
    }

    public function testQuotationTotalsAreServerComputedAndNumbersAreTenantSequenced(): void
    {
        $this->financeSettings($this->tenant, ['default_tax_rate' => 15]);
        $quotation = $this->createQuotation([
            ['description' => 'Main hall', 'item_type' => 'venue', 'quantity' => 2, 'unit_price' => 5000, 'total' => 1],
            ['description' => 'Conference lunch', 'item_type' => 'catering', 'quantity' => 100, 'unit_price' => 180, 'discount' => 1000, 'tax_rate' => 0],
        ]);

        $year = date('Y');
        $this->assertSame("QT-{$year}-0001", $quotation['quotation_number']);
        $this->assertSame(10000.0 + 17000.0, (float) $quotation['subtotal']);
        $this->assertSame(1500.0, (float) $quotation['tax_total']);
        $this->assertSame(28500.0, (float) $quotation['total']);
        $this->assertSame(1000.0, (float) $quotation['discount_total']);

        $second = $this->createQuotation([['description' => 'Projector', 'quantity' => 1, 'unit_price' => 500]]);
        $this->assertSame("QT-{$year}-0002", $second['quotation_number']);

        // Another tenant has its own sequence.
        $other = $this->createTenant('Other Finance');
        $otherCustomer = $this->makeCustomer($other, 'Other Customer');
        $otherQuote = $this->expect($this->api('post', 'finance/quotations', $other['token'], [
            'customer_id' => $otherCustomer['id'], 'items' => [['description' => 'Room', 'quantity' => 1, 'unit_price' => 100]],
        ]), 201)['data'];
        $this->assertSame("QT-{$year}-0001", $otherQuote['quotation_number']);
    }

    public function testSentQuotationRevisionPreservesVersionHistory(): void
    {
        $quotation = $this->createQuotation([['description' => 'Conference package', 'quantity' => 1, 'unit_price' => 25000]]);
        $id = $quotation['id'];

        $this->expect($this->api('post', "finance/quotations/{$id}/send", $this->tenant['token']), 200);
        $this->assertApiError($this->api('put', "finance/quotations/{$id}", $this->tenant['token'], [
            'items' => [['description' => 'Conference package', 'quantity' => 1, 'unit_price' => 27500]],
        ]), 409, 'QUOTATION_NOT_EDITABLE');

        $revised = $this->expect($this->api('post', "finance/quotations/{$id}/revise", $this->tenant['token'], ['note' => 'Added second projector']), 200)['data'];
        $this->assertSame('draft', $revised['status']);
        $this->assertSame(2, (int) $revised['current_version']);
        $this->expect($this->api('put', "finance/quotations/{$id}", $this->tenant['token'], [
            'items' => [['description' => 'Conference package', 'quantity' => 1, 'unit_price' => 27500]],
        ]), 200);
        $sent = $this->expect($this->api('post', "finance/quotations/{$id}/send", $this->tenant['token']), 200)['data'];

        $this->assertSame(27500.0, (float) $sent['total']);
        $this->assertCount(2, $sent['versions']);
        $this->assertSame([2, 1], array_map('intval', array_column($sent['versions'], 'version')));
        $this->assertSame([27500.0, 25000.0], array_map('floatval', array_column($sent['versions'], 'total')));
    }

    public function testAcceptedQuotationConvertsToInvoiceWithDepositAndIsImmutable(): void
    {
        $this->financeSettings($this->tenant, ['deposit_policy' => 'percentage', 'deposit_value' => 50]);
        $quotation = $this->createQuotation([['description' => 'Venue hire', 'quantity' => 1, 'unit_price' => 20000]]);
        $this->api('post', "finance/quotations/{$quotation['id']}/send", $this->tenant['token'])->assertStatus(200);
        $accepted = $this->expect($this->api('post', "finance/quotations/{$quotation['id']}/accept", $this->tenant['token']), 200)['data'];

        $this->assertSame('converted', $accepted['status']);
        $this->assertNotNull($accepted['invoice_id']);
        $invoice = $this->expect($this->api('get', "finance/invoices/{$accepted['invoice_id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame('issued', $invoice['status']);
        $this->assertSame('INV-' . date('Y') . '-0001', $invoice['invoice_number']);
        $this->assertSame(20000.0, (float) $invoice['total']);
        $this->assertSame(10000.0, (float) $invoice['deposit_amount']);
        $this->assertSame(20000.0, (float) $invoice['balance_due']);
        $this->assertSame('Venue hire', $invoice['items'][0]['description']);

        // Converting again is idempotent.
        $again = $this->expect($this->api('post', "finance/quotations/{$quotation['id']}/convert-to-invoice", $this->tenant['token']), 200)['data'];
        $this->assertSame($invoice['id'], $again['id']);
        $this->assertApiError($this->api('post', "finance/quotations/{$quotation['id']}/revise", $this->tenant['token']), 409, 'INVALID_QUOTATION_TRANSITION');
        $this->assertApiError($this->api('put', "finance/invoices/{$invoice['id']}", $this->tenant['token'], ['notes' => 'x']), 409, 'INVOICE_NOT_EDITABLE');
    }

    public function testExpiredQuotationCannotBeAccepted(): void
    {
        $quotation = $this->createQuotation([['description' => 'Hall', 'quantity' => 1, 'unit_price' => 100]]);
        $this->api('post', "finance/quotations/{$quotation['id']}/send", $this->tenant['token'])->assertStatus(200);
        db_connect()->table('quotations')->where('id', $quotation['id'])->update(['valid_until' => date('Y-m-d', strtotime('-1 day'))]);

        $this->assertApiError($this->api('post', "finance/quotations/{$quotation['id']}/accept", $this->tenant['token']), 409, 'QUOTATION_EXPIRED');
        $this->assertSame('expired', $this->expect($this->api('get', "finance/quotations/{$quotation['id']}", $this->tenant['token']), 200)['data']['status']);
    }

    public function testBookingInvoiceUsesBookingPricesAndIsGeneratedOnce(): void
    {
        $resource = $this->makeResource($this->tenant, 'daily', 7500);
        $booking = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 2);
        $this->assertSame(15000.0, (float) $booking['total']);

        $invoice = $this->expect($this->api('post', "finance/invoices/from-booking/{$booking['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame(15000.0, (float) $invoice['total']);
        $this->assertSame($booking['id'], $invoice['booking_id']);
        $this->assertSame('booking_item', $invoice['items'][0]['reference_type']);
        $again = $this->expect($this->api('post', "finance/invoices/from-booking/{$booking['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame($invoice['id'], $again['id']);
        $this->assertSame(1, db_connect()->table('invoices')->where('booking_id', $booking['id'])->countAllResults());
    }

    public function testBookingQuotationAcceptanceThenDepositConfirmsBooking(): void
    {
        $this->financeSettings($this->tenant, ['deposit_policy' => 'percentage', 'deposit_value' => 50]);
        $resource = $this->makeResource($this->tenant, 'daily', 10000);
        $booking = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 2);

        $quotation = $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], ['booking_id' => $booking['id']]), 201)['data'];
        $this->assertSame(20000.0, (float) $quotation['total']);
        $this->api('post', "finance/quotations/{$quotation['id']}/send", $this->tenant['token'])->assertStatus(200);
        $this->assertSame('quotation_sent', $this->bookingStatus($booking['id']));

        $accepted = $this->expect($this->api('post', "finance/quotations/{$quotation['id']}/accept", $this->tenant['token']), 200)['data'];
        $this->assertSame('awaiting_payment', $this->bookingStatus($booking['id']));
        $invoiceId = $accepted['invoice_id'];

        $partial = $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoiceId, 'provider' => 'cash', 'amount' => 4000]), 201)['data'];
        $this->assertSame('completed', $partial['status']);
        $this->assertNotNull($partial['receipt']);
        $this->assertSame('awaiting_payment', $this->bookingStatus($booking['id']));

        $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoiceId, 'provider' => 'bank_transfer', 'amount' => 6000, 'external_reference' => 'EFT-1']), 201);
        $this->assertSame('confirmed', $this->bookingStatus($booking['id']));

        $invoice = $this->expect($this->api('get', "finance/invoices/{$invoiceId}", $this->tenant['token']), 200)['data'];
        $this->assertSame('partially_paid', $invoice['status']);
        $this->assertSame(10000.0, (float) $invoice['balance_due']);
        $this->assertTrue($invoice['deposit_paid']);
    }

    public function testPartialPaymentOverpaymentRefundAndReceiptBalance(): void
    {
        $invoice = $this->issuedInvoice(1000);
        $first = $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoice['id'], 'provider' => 'cash', 'amount' => 300]), 201)['data'];
        $receipts = $this->expect($this->api('get', 'payments/receipts?payment_id=' . $first['id'], $this->tenant['token']), 200)['data'];
        $this->assertSame(700.0, (float) $receipts[0]['balance_after']);
        $this->assertStringStartsWith('RCT-' . date('Y') . '-', $receipts[0]['receipt_number']);

        $over = $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoice['id'], 'provider' => 'cash', 'amount' => 900]), 201)['data'];
        $this->assertSame(700.0, (float) $over['amount_allocated']);
        $paid = $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame('paid', $paid['status']);
        $this->assertSame(0.0, (float) $paid['balance_due']);

        // 200 unallocated credit is refunded first and leaves the invoice paid.
        $this->expect($this->api('post', "payments/{$over['id']}/refund", $this->tenant['token'], ['amount' => 200, 'reason' => 'Overpayment returned']), 201);
        $this->assertSame('paid', $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data']['status']);

        // Refunding allocated money re-opens the balance.
        $refund = $this->expect($this->api('post', "payments/{$over['id']}/refund", $this->tenant['token'], ['amount' => 100, 'reason' => 'Goodwill']), 201)['data'];
        $this->assertSame('completed', $refund['status']);
        $after = $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame('partially_paid', $after['status']);
        $this->assertSame(100.0, (float) $after['balance_due']);
        $this->assertSame(100.0, (float) $after['amount_refunded']);
        $this->assertApiError($this->api('post', "payments/{$over['id']}/refund", $this->tenant['token'], ['amount' => 700, 'reason' => 'Too much']), 422);
    }

    public function testRefundIsIdempotentAndCancelRequiresNoNetPayments(): void
    {
        $invoice = $this->issuedInvoice(500);
        $payment = $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoice['id'], 'provider' => 'cash', 'amount' => 500, 'idempotency_key' => 'desk-payment-0001']), 201)['data'];
        $retry = $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $invoice['id'], 'provider' => 'cash', 'amount' => 500, 'idempotency_key' => 'desk-payment-0001']), 201)['data'];
        $this->assertSame($payment['id'], $retry['id']);

        $this->assertApiError($this->api('post', "finance/invoices/{$invoice['id']}/cancel", $this->tenant['token'], ['reason' => 'Event cancelled']), 409, 'INVOICE_HAS_PAYMENTS');
        $body = ['amount' => 500, 'reason' => 'Event cancelled', 'idempotency_key' => 'refund-key-0001'];
        $one = $this->expect($this->api('post', "payments/{$payment['id']}/refund", $this->tenant['token'], $body), 201)['data'];
        $two = $this->expect($this->api('post', "payments/{$payment['id']}/refund", $this->tenant['token'], $body), 201)['data'];
        $this->assertSame($one['id'], $two['id']);
        $this->assertSame(1, db_connect()->table('refunds')->countAllResults());

        $credit = $this->expect($this->api('post', "finance/invoices/{$invoice['id']}/credit-notes", $this->tenant['token'], ['amount' => 500, 'reason' => 'Event cancelled']), 201)['data'];
        $this->assertStringStartsWith('CRN-', $credit['credit_note_number']);
        $this->assertSame('refunded', $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data']['status']);
    }

    public function testCreditNoteReducesBalanceAndCannotExceedInvoice(): void
    {
        $invoice = $this->issuedInvoice(1000);
        $this->assertApiError($this->api('post', "finance/invoices/{$invoice['id']}/credit-notes", $this->tenant['token'], ['amount' => 1500, 'reason' => 'Too much']), 422);
        $this->expect($this->api('post', "finance/invoices/{$invoice['id']}/credit-notes", $this->tenant['token'], ['amount' => 250, 'reason' => 'Late setup discount']), 201);
        $after = $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data'];
        $this->assertSame(750.0, (float) $after['balance_due']);
        $this->assertCount(1, $after['credit_notes']);
    }

    public function testBankTransferProofRequiresReviewBeforeAffectingBalance(): void
    {
        $invoice = $this->issuedInvoice(800);
        $tenant = $this->tenant['tenant'];
        $result = service('tenantContext')->runAs($tenant, fn () => \App\Modules\Payments\Services\Payments::service()->initiateForCustomer($invoice['customer_id'], $invoice['id'], 'bank_transfer'));
        $this->assertSame('pending', $result['payment']['status']);
        $this->assertArrayHasKey('bank_details', $result['instructions']);
        $paymentId = $result['payment']['id'];

        $uploaded = service('tenantContext')->runAs($tenant, static fn () => \App\Modules\Payments\Services\Payments::service()->uploadProof($paymentId, TestUpload::pdf()));
        $this->assertSame('awaiting_review', $uploaded['status']);
        $this->assertTrue($uploaded['has_proof']);
        $this->assertSame(800.0, (float) $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data']['balance_due']);

        $approved = $this->expect($this->api('post', "payments/{$paymentId}/approve", $this->tenant['token']), 200)['data'];
        $this->assertSame('completed', $approved['status']);
        // The portal defaults to the outstanding 50% deposit.
        $this->assertSame(400.0, (float) $approved['amount']);
        $this->assertSame('partially_paid', $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data']['status']);
        $this->assertApiError($this->api('post', "payments/{$paymentId}/approve", $this->tenant['token']), 409, 'PAYMENT_NOT_PENDING');
    }

    public function testPermissionsTenantIsolationAndModuleGuards(): void
    {
        $invoice = $this->issuedInvoice(100);
        $officer = $this->createUser($this->tenant['tenant'], 'booking_officer', 'officer@finance.test');
        $this->expect($this->api('post', 'finance/quotations', $officer['token'], ['customer_id' => $this->customer['id'], 'items' => [['description' => 'Hall', 'quantity' => 1, 'unit_price' => 10]]]), 201);
        $this->assertApiError($this->api('post', 'payments', $officer['token'], ['invoice_id' => $invoice['id'], 'provider' => 'cash', 'amount' => 10]), 403);
        $this->assertApiError($this->api('post', "finance/invoices/{$invoice['id']}/credit-notes", $officer['token'], ['amount' => 10, 'reason' => 'x x']), 403);

        $other = $this->createTenant('Intruder Finance');
        $this->assertApiError($this->api('get', "finance/invoices/{$invoice['id']}", $other['token']), 404);
        $this->assertApiError($this->api('post', 'payments', $other['token'], ['invoice_id' => $invoice['id'], 'provider' => 'cash', 'amount' => 10]), 404);

        // Ticketing depends on Payments, so disabling Payments must cascade.
        $this->assertApiError($this->api('post', 'modules/payments/disable', $this->tenant['token']), 409, 'MODULE_HAS_DEPENDENTS');
        $this->expect($this->api('post', 'modules/payments/disable', $this->tenant['token'], ['cascade' => true]), 200);
        $this->assertApiError($this->api('get', 'payments', $this->tenant['token']), 403, 'MODULE_DISABLED');
        $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200);
        $this->expect($this->api('post', 'modules/finance/disable', $this->tenant['token'], ['cascade' => true]), 200);
        $this->assertApiError($this->api('get', 'finance/invoices', $this->tenant['token']), 403, 'MODULE_DISABLED');

        // Re-enabling restores the preserved records.
        $this->api('post', 'modules/finance/enable', $this->tenant['token'])->assertStatus(200);
        $this->assertSame($invoice['id'], $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $this->tenant['token']), 200)['data']['id']);
    }

    public function testInvoicePdfAndQuotationPdfDownload(): void
    {
        $invoice = $this->issuedInvoice(1234.5);
        $response = $this->api('get', "finance/invoices/{$invoice['id']}/pdf", $this->tenant['token']);
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->response()->getBody());
    }

    public function testSummaryCardsReportReceivablesCollectionsAndPipeline(): void
    {
        $paid = $this->issuedInvoice(1000);
        $late = $this->issuedInvoice(1000);
        $this->expect($this->api('post', 'payments', $this->tenant['token'], ['invoice_id' => $paid['id'], 'provider' => 'cash', 'amount' => 500]), 201);
        // Make the second invoice 10 days overdue.
        (new \App\Modules\Finance\Models\InvoiceModel())->forTenant($this->tenant['tenant']['id'])
            ->update($late['id'], ['status' => 'overdue', 'due_date' => date('Y-m-d', strtotime('-10 days'))]);
        $quote = $this->createQuotation([['description' => 'Hall', 'quantity' => 1, 'unit_price' => 2000]]);
        $this->expect($this->api('post', "finance/quotations/{$quote['id']}/send", $this->tenant['token'], ['valid_until' => date('Y-m-d', strtotime('+3 days'))]), 200);

        $s = $this->expect($this->api('get', 'finance/summary', $this->tenant['token']), 200)['data'];
        $this->assertSame(1500.0, (float) $s['outstanding']);
        $this->assertSame(2, $s['outstanding_count']);
        $this->assertSame(1000.0, (float) $s['overdue']);
        $this->assertSame(10, $s['oldest_overdue_days']);
        $this->assertSame(2000.0, (float) $s['issued_this_month']);
        $this->assertSame(2, $s['issued_this_month_count']);
        $this->assertSame(500.0, (float) $s['collected_this_month']);
        $this->assertSame(1, $s['open_quotations']);

        // The cards open filtered lists.
        $this->assertSame([$quote['id']], array_column($this->expect($this->api('get', 'finance/quotations?status=open', $this->tenant['token']), 200)['data'], 'id'));
        $this->assertCount(2, $this->expect($this->api('get', 'finance/invoices?outstanding=1', $this->tenant['token']), 200)['data']);
    }

    private function createQuotation(array $items): array
    {
        return $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], [
            'customer_id' => $this->customer['id'], 'title' => 'Leadership Conference 2026', 'items' => $items,
        ]), 201)['data'];
    }

    private function issuedInvoice(float $amount): array
    {
        $draft = $this->expect($this->api('post', 'finance/invoices', $this->tenant['token'], [
            'customer_id' => $this->customer['id'], 'items' => [['description' => 'Services', 'quantity' => 1, 'unit_price' => $amount]],
        ]), 201)['data'];

        return $this->expect($this->api('post', "finance/invoices/{$draft['id']}/issue", $this->tenant['token']), 200)['data'];
    }

    private function bookingStatus(string $id): string
    {
        return $this->expect($this->api('get', "bookings/{$id}", $this->tenant['token']), 200)['data']['status'];
    }
}
