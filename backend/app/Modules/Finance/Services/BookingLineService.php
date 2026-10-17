<?php

namespace App\Modules\Finance\Services;

use App\Core\Contracts\BookingLineProvider;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Money;
use App\Modules\Bookings\Models\BookingItemModel;
use App\Modules\Bookings\Models\BookingModel;

/**
 * Builds commercial lines from a booking's stored pricing snapshots plus
 * the lines contributed by other enabled modules (stay extras, catering).
 * Nothing is re-priced here: the booking engine already fixed the prices.
 */
final class BookingLineService
{
    public function booking(string $bookingId): array
    {
        return (new BookingModel())->find($bookingId) ?? throw new NotFoundException('Booking not found.');
    }

    /** @return list<array> raw line inputs for LineCalculator */
    public function lines(array $booking): array
    {
        $lines = [];
        foreach ((new BookingItemModel())->where('booking_id', $booking['id'])->orderBy('start_datetime')->findAll() as $item) {
            $snapshot = is_array($item['pricing_snapshot']) ? $item['pricing_snapshot'] : [];
            $totalCents = Money::cents($item['total']);
            $quantity = max(1, (int) $item['quantity']);
            if ($totalCents % $quantity !== 0) {
                $quantity = 1;
            }
            $nightly = $item['booking_mode'] === 'nightly';
            $lines[] = [
                'item_type' => isset($snapshot['room_type_id']) ? 'accommodation' : 'resource',
                'reference_type' => 'booking_item',
                'reference_id' => $item['id'],
                'description' => $item['description'],
                'detail' => $nightly
                    ? sprintf('%s → %s%s', $item['check_in_date'], $item['check_out_date'], isset($snapshot['nights']) ? ' · ' . $snapshot['nights'] . ' night(s)' : '')
                    : sprintf('%s – %s', substr((string) $item['start_datetime'], 0, 16), substr((string) $item['end_datetime'], 0, 16)),
                'quantity' => $quantity,
                'unit' => $item['pricing_unit'],
                'unit_price' => Money::amount(intdiv($totalCents, $quantity)),
                'metadata' => ['resource_id' => $item['resource_id']],
            ];
        }

        foreach (service('moduleService')->extensions('finance.booking_lines') as $provider) {
            if ($provider instanceof BookingLineProvider) {
                array_push($lines, ...$provider->linesForBooking($booking));
            }
        }

        return $lines;
    }

    /** Deposit already configured on the booked resources (resource policy). */
    public function resourceDepositCents(array $booking): int
    {
        return Money::cents($booking['deposit_required'] ?? 0);
    }
}
