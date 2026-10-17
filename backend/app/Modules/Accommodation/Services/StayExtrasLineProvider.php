<?php

namespace App\Modules\Accommodation\Services;

use App\Core\Contracts\BookingLineProvider;
use App\Core\Support\Money;
use App\Modules\Accommodation\Models\ExtraModel;
use App\Modules\Accommodation\Models\StayExtraModel;
use App\Modules\Accommodation\Models\StayModel;

/** Contributes priced stay extras (breakfast, transfers, ...) to booking invoices. */
final class StayExtrasLineProvider implements BookingLineProvider
{
    public function linesForBooking(array $booking): array
    {
        $stays = (new StayModel())->where('booking_id', $booking['id'])->findAll();
        if ($stays === []) {
            return [];
        }
        $extras = (new StayExtraModel())->whereIn('stay_id', array_column($stays, 'id'))->findAll();
        $names = $extras === [] ? [] : array_column((new ExtraModel())->whereIn('id', array_unique(array_column($extras, 'extra_id')))->findAll(), null, 'id');

        return array_map(static function (array $extra) use ($names): array {
            $definition = $names[$extra['extra_id']] ?? null;
            $total = Money::cents($extra['total']);
            $quantity = max(1, (int) $extra['quantity']);
            if ($total % $quantity !== 0) {
                $quantity = 1;
            }

            return [
                'item_type' => 'extra',
                'reference_type' => 'stay_extra',
                'reference_id' => $extra['id'],
                'description' => $definition['name'] ?? 'Stay extra',
                'detail' => trim(implode(' · ', array_filter([
                    (int) $extra['nights'] > 0 ? $extra['nights'] . ' night(s)' : null,
                    (int) $extra['persons'] > 0 ? $extra['persons'] . ' person(s)' : null,
                ]))) ?: null,
                'quantity' => $quantity,
                'unit' => $definition['pricing_type'] ?? null,
                'unit_price' => Money::amount(intdiv($total, $quantity)),
            ];
        }, $extras);
    }
}
