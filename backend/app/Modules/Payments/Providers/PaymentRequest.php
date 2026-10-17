<?php

namespace App\Modules\Payments\Providers;

final class PaymentRequest
{
    public function __construct(
        public readonly string $paymentId,
        public readonly string $paymentNumber,
        public readonly int $amountCents,
        public readonly string $currency,
        /** 'staff' (recorded by a user) or 'customer' (self-service). */
        public readonly string $channel,
        public readonly ?string $invoiceNumber = null,
        public readonly ?string $externalReference = null,
    ) {
    }
}
