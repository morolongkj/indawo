<?php

namespace Tests\Support\Modules;

use App\Core\Modules\ModuleDefinition;

/** Fixture module contributing to the "resources.occupancy" extension point. */
final class OccupancyModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'test_occupancy';
    }

    public function name(): string
    {
        return 'Test Occupancy';
    }

    public function dependencies(): array
    {
        return ['resources'];
    }

    public function extensions(): array
    {
        return ['resources.occupancy' => [FakeOccupancyProvider::class]];
    }
}
