<?php

namespace App\Modules\Branches;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Branches\Models\BranchModel;
use CodeIgniter\Router\RouteCollection;

final class BranchesModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'branches';
    }

    public function name(): string
    {
        return 'Branches';
    }

    public function description(): string
    {
        return 'Locations an organisation operates from, with staff branch access.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function dependencies(): array
    {
        return ['organisations'];
    }

    public function icon(): string
    {
        return 'bi-geo-alt';
    }

    public function sortOrder(): int
    {
        return 2;
    }

    public function permissions(): array
    {
        return [
            'branch.view'   => 'View branches',
            'branch.create' => 'Create branches',
            'branch.update' => 'Update branches',
            'branch.delete' => 'Delete branches',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'branches', 'label' => 'Branches', 'icon' => 'bi-geo-alt', 'route' => '/branches', 'permission' => 'branch.view', 'section' => 'Administration', 'order' => 80],
        ];
    }

    public function settingsSections(): array
    {
        return [
            ['key' => 'branches', 'label' => 'Branches', 'icon' => 'bi-geo-alt', 'route' => '/branches', 'permission' => 'branch.view', 'order' => 30],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('branches', ['namespace' => 'App\Modules\Branches\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'BranchesController::index', ['filter' => 'permission:branch.view']);
            $routes->post('', 'BranchesController::create', ['filter' => 'permission:branch.create']);
            $routes->get('(:uuid)', 'BranchesController::show/$1', ['filter' => 'permission:branch.view']);
            $routes->put('(:uuid)', 'BranchesController::update/$1', ['filter' => 'permission:branch.update']);
            $routes->delete('(:uuid)', 'BranchesController::delete/$1', ['filter' => 'permission:branch.delete']);
        });
    }

    public function usageCounters(): array
    {
        return ['branches' => static fn (): int => (new BranchModel())->countAllResults()];
    }

    public function dashboardCards(): array
    {
        return [[
            'key'        => 'branches',
            'label'      => 'Branches',
            'icon'       => 'bi-geo-alt',
            'permission' => 'branch.view',
            'route'      => '/branches',
            'resolve'    => static fn (): int => (new BranchModel())->where('is_active', 1)->countAllResults(),
        ]];
    }
}
