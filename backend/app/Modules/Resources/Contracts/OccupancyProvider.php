<?php

namespace App\Modules\Resources\Contracts;

use App\Modules\Resources\Availability\Occupancy;

/**
 * Extension point "resources.occupancy".
 *
 * Other modules (Bookings, Accommodation, Events …) implement this to tell
 * the availability engine which resources they occupy. The Resources module
 * never depends on those modules; they register providers through their
 * manifest: extensions() => ['resources.occupancy' => [MyProvider::class]].
 */
interface OccupancyProvider
{
    /**
     * Occupancies overlapping [$from, $to) for the given resources, in the
     * current tenant context. Wall-clock datetimes ('Y-m-d H:i:s').
     *
     * @param list<string> $resourceIds
     * @param string|null  $ignoreReference e.g. the booking being edited
     *
     * @return list<Occupancy>
     */
    public function occupancies(array $resourceIds, string $from, string $to, ?string $ignoreReference = null): array;
}
