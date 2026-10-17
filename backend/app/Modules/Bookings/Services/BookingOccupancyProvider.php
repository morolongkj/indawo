<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Models\BookingItemModel;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Resources\Availability\Occupancy;
use App\Modules\Resources\Contracts\OccupancyProvider;
use DateTimeImmutable;
use DateTimeZone;

final class BookingOccupancyProvider implements OccupancyProvider
{
    public function occupancies(array $resourceIds, string $from, string $to, ?string $ignoreReference = null): array
    {
        if ($resourceIds === []) {
            return [];
        }

        $timezone = service('tenantContext')->tenant()['timezone'] ?? 'Africa/Maseru';
        $now = (new DateTimeImmutable('now', new DateTimeZone($timezone)))->format('Y-m-d H:i:s');
        $model = (new BookingItemModel())
            ->select('booking_items.*, bookings.booking_number, bookings.title AS booking_title, bookings.status AS booking_status')
            ->join('bookings', 'bookings.id = booking_items.booking_id')
            ->whereIn('booking_items.resource_id', $resourceIds)
            ->where('booking_items.start_datetime <', $to)
            ->where('booking_items.end_datetime >', $from)
            ->whereIn('bookings.status', BookingModel::OCCUPYING_STATUSES)
            ->where('bookings.deleted_at', null)
            ->groupStart()
                ->where('bookings.hold_expires_at', null)
                ->orWhere('bookings.hold_expires_at >', $now)
            ->groupEnd();

        if ($ignoreReference !== null) {
            $model->where('booking_items.booking_id !=', $ignoreReference);
        }

        return array_map(static fn (array $row): Occupancy => new Occupancy(
            $row['resource_id'],
            $row['start_datetime'],
            $row['end_datetime'],
            (int) $row['quantity'],
            'booking',
            $row['booking_id'],
            $row['booking_number'] . ' · ' . $row['booking_title'],
            $row['booking_status'],
        ), $model->findAll());
    }
}
