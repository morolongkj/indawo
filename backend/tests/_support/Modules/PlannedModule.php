<?php

namespace Tests\Support\Modules;

use App\Core\Modules\ModuleDefinition;

/** Test fixture: catalogued but not yet implemented. */
final class PlannedModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'test_planned';
    }

    public function name(): string
    {
        return 'Test Planned';
    }

    public function status(): string
    {
        return self::STATUS_PLANNED;
    }
}
