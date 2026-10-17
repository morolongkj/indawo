<?php

namespace App\Modules\Payments\Providers;

/** Implemented by online gateways that notify Indawo through a webhook. */
interface HandlesCallbacks
{
    /** Authenticates the raw callback and returns our payment number, or null if invalid. */
    public function paymentNumberFromCallback(array $payload, array $headers): ?string;
}
