<?php

namespace Tests\Support\Modules;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Test fixture: an available module with no dependencies. */
final class AlphaModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'test_alpha';
    }

    public function name(): string
    {
        return 'Test Alpha';
    }

    public function permissions(): array
    {
        return ['alpha.view' => 'View alpha'];
    }

    public function features(): array
    {
        return ['alpha_feature' => ['name' => 'Alpha feature', 'default' => false]];
    }

    public function navigation(): array
    {
        return [['key' => 'alpha', 'label' => 'Alpha', 'icon' => 'bi-a', 'route' => '/alpha', 'permission' => 'alpha.view']];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('test-alpha/ping', '\Tests\Support\Modules\PingController::alpha', ['filter' => 'permission:alpha.view']);
    }
}
