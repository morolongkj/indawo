<?php

namespace App\Modules\Payments\Providers;

/**
 * Shared behaviour for methods settled outside Indawo (cash, EFT, card
 * machine): staff confirmation is the verification step.
 */
abstract class OfflineProvider implements PaymentProviderInterface
{
    public function initiatePayment(PaymentRequest $request): ProviderResult
    {
        return $request->channel === 'staff'
            ? new ProviderResult(ProviderResult::COMPLETED, $request->externalReference)
            : new ProviderResult(ProviderResult::PENDING, null, $this->instructions($request));
    }

    public function verifyPayment(array $payment, array $payload = []): ProviderResult
    {
        // Offline payments are verified by a person reviewing the proof.
        return new ProviderResult(! empty($payment['proof_path']) ? ProviderResult::AWAITING_REVIEW : ProviderResult::PENDING, $payment['provider_reference'] ?? null);
    }

    public function getPaymentStatus(array $payment): ProviderResult
    {
        return new ProviderResult((string) $payment['status'], $payment['provider_reference'] ?? null);
    }

    public function refundPayment(array $payment, int $amountCents, string $reason): ProviderResult
    {
        return new ProviderResult(ProviderResult::COMPLETED, null, [], ['refunded_offline' => true]);
    }

    protected function instructions(PaymentRequest $request): array
    {
        return ['reference' => $request->invoiceNumber ?? $request->paymentNumber];
    }
}
