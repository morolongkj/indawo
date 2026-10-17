<?php

namespace App\Modules\Payments\Providers;

final class CashProvider extends OfflineProvider
{
    public function key(): string { return 'cash'; }

    public function label(): string { return 'Cash'; }

    public function capabilities(): array
    {
        return ['customer_initiated' => false, 'requires_proof' => false, 'online' => false, 'refunds' => true];
    }
}
