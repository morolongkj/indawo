<?php

namespace App\Modules\Payments\Providers;

final class BankTransferProvider extends OfflineProvider
{
    public function __construct(private readonly array $bankDetails = [])
    {
    }

    public function key(): string { return 'bank_transfer'; }

    public function label(): string { return 'Bank transfer (EFT)'; }

    public function capabilities(): array
    {
        return ['customer_initiated' => true, 'requires_proof' => true, 'online' => false, 'refunds' => true];
    }

    protected function instructions(PaymentRequest $request): array
    {
        return [
            'reference' => $request->invoiceNumber ?? $request->paymentNumber,
            'bank_details' => array_intersect_key($this->bankDetails, array_flip(['bank_name', 'account_name', 'account_number', 'branch_code', 'swift_code'])),
            'next_step' => 'Transfer the amount using the reference shown, then upload your proof of payment.',
        ];
    }
}
