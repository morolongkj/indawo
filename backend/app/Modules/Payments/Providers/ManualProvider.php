<?php

namespace App\Modules\Payments\Providers;

/** Any other offline method recorded by staff (card machine, cheque, mobile money received manually). */
final class ManualProvider extends OfflineProvider
{
    public function key(): string { return 'manual'; }

    public function label(): string { return 'Manual payment'; }

    public function capabilities(): array
    {
        return ['customer_initiated' => true, 'requires_proof' => true, 'online' => false, 'refunds' => true];
    }
}
