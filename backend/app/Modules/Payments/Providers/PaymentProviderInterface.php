<?php

namespace App\Modules\Payments\Providers;

/**
 * Contract every payment method implements. Bookings, invoices and tickets
 * never talk to a provider directly; PaymentService does, so adding M-Pesa,
 * EcoCash, Stripe, etc. is a new class plus a registry entry.
 */
interface PaymentProviderInterface
{
    public function key(): string;

    public function label(): string;

    /**
     * @return array{customer_initiated:bool, requires_proof:bool, online:bool, refunds:bool}
     */
    public function capabilities(): array;

    /** Starts a payment. Staff-recorded offline payments complete immediately. */
    public function initiatePayment(PaymentRequest $request): ProviderResult;

    /** Verifies a callback/webhook payload or an uploaded proof for a stored payment. */
    public function verifyPayment(array $payment, array $payload = []): ProviderResult;

    /** Polls the provider for the current state of a stored payment. */
    public function getPaymentStatus(array $payment): ProviderResult;

    /** Returns money to the payer. Offline methods record a staff-confirmed refund. */
    public function refundPayment(array $payment, int $amountCents, string $reason): ProviderResult;
}
