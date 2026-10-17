<?php

namespace Tests\Support\Modules;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Test fixture: depends on test_alpha (like TICKETING requires EVENTS). */
final class BetaModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'test_beta';
    }

    public function name(): string
    {
        return 'Test Beta';
    }

    public function dependencies(): array
    {
        return ['test_alpha'];
    }

    public function permissions(): array
    {
        return ['beta.view' => 'View beta'];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('test-beta/ping', '\Tests\Support\Modules\PingController::beta', ['filter' => 'permission:beta.view']);
    }
}
