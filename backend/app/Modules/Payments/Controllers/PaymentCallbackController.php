<?php

namespace App\Modules\Payments\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Payments\Services\Payments;
use CodeIgniter\HTTP\ResponseInterface;

/** Public webhook endpoint for online gateways (/public/{slug}/payments/callback/{provider}). */
final class PaymentCallbackController extends ApiController
{
    public function handle(string $slug, string $provider): ResponseInterface
    {
        $payload = $this->request->getJSON(true) ?? $this->request->getPost() ?? [];
        $headers = array_map(static fn ($h) => $h->getValueLine(), $this->request->headers());
        $payment = Payments::service()->handleCallback($provider, is_array($payload) ? $payload : [], $headers);

        return $this->ok(['payment_number' => $payment['payment_number'], 'status' => $payment['status']]);
    }
}
