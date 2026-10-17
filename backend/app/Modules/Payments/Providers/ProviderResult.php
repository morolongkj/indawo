<?php

namespace App\Modules\Payments\Providers;

final class ProviderResult
{
    public const PENDING = 'pending';
    public const AWAITING_REVIEW = 'awaiting_review';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';

    /**
     * @param array $instructions customer-facing next steps (bank details, USSD prompt, redirect URL)
     * @param array $data provider metadata safe to persist (never secrets)
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $providerReference = null,
        public readonly array $instructions = [],
        public readonly array $data = [],
        public readonly ?string $message = null,
    ) {
    }
}
