<?php

namespace Tests\Support\Modules;

use App\Modules\Resources\Availability\Occupancy;
use App\Modules\Resources\Contracts\OccupancyProvider;

/** Test double for modules that contribute occupancy to Resources. */
final class FakeOccupancyProvider implements OccupancyProvider
{
    /** @var list<Occupancy> */
    public static array $occupancies = [];

    public function occupancies(array $resourceIds, string $from, string $to, ?string $ignoreReference = null): array
    {
        return array_values(array_filter(
            self::$occupancies,
            static fn (Occupancy $o) => in_array($o->resourceId, $resourceIds, true)
                && $o->start < $to && $o->end > $from
                && ($ignoreReference === null || $o->reference !== $ignoreReference),
        ));
    }
}
