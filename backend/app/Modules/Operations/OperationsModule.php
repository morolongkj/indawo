<?php

namespace App\Modules\Operations;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Operations\Models\OperationalTaskModel;
use CodeIgniter\Router\RouteCollection;

/** Teams, operational tasks with checklists, and booking/event task templates. */
final class OperationsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'operations';
    }

    public function name(): string
    {
        return 'Operations';
    }

    public function description(): string
    {
        return 'Teams, operational tasks with checklists and automatic task lists for bookings and events.';
    }

    public function dependencies(): array
    {
        return ['users'];
    }

    public function icon(): string
    {
        return 'bi-list-check';
    }

    public function sortOrder(): int
    {
        return 20;
    }

    public function permissions(): array
    {
        return [
            'operations.task.view' => 'View tasks',
            'operations.task.work' => 'Start and complete tasks assigned to me or my team',
            'operations.task.manage' => 'Create, assign and cancel any task',
            'operations.team.manage' => 'Manage teams and task templates',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'tasks', 'label' => 'Tasks', 'icon' => 'bi-list-check', 'route' => '/operations/tasks', 'permission' => 'operations.task.view', 'section' => 'Operations', 'order' => 63],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('operations', ['namespace' => 'App\Modules\Operations\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('tasks', 'OperationsController::index', ['filter' => 'permission:operations.task.view']);
            $routes->post('tasks', 'OperationsController::create', ['filter' => 'permission:operations.task.manage']);
            $routes->get('tasks/(:uuid)', 'OperationsController::show/$1', ['filter' => 'permission:operations.task.view']);
            $routes->put('tasks/(:uuid)', 'OperationsController::update/$1', ['filter' => 'permission:operations.task.manage']);
            $routes->post('tasks/(:uuid)/assign', 'OperationsController::assign/$1', ['filter' => 'permission:operations.task.manage']);
            $routes->post('tasks/(:uuid)/(start|complete|block|resume|cancel)', 'OperationsController::transition/$1/$2', ['filter' => 'permission:operations.task.work']);
            $routes->put('tasks/(:uuid)/checklist/(:uuid)', 'OperationsController::checklistItem/$1/$2', ['filter' => 'permission:operations.task.work']);
            $routes->get('templates', 'OperationsController::templates', ['filter' => 'permission:operations.task.view']);
            $routes->post('templates', 'OperationsController::saveTemplate', ['filter' => 'permission:operations.team.manage']);
            $routes->put('templates/(:uuid)', 'OperationsController::saveTemplate/$1', ['filter' => 'permission:operations.team.manage']);
            $routes->post('templates/(:uuid)/generate', 'OperationsController::generate/$1', ['filter' => 'permission:operations.task.manage']);
            $routes->get('teams', 'OperationsController::teams', ['filter' => 'permission:operations.task.view']);
            $routes->post('teams', 'OperationsController::saveTeam', ['filter' => 'permission:operations.team.manage']);
            $routes->put('teams/(:uuid)', 'OperationsController::saveTeam/$1', ['filter' => 'permission:operations.team.manage']);
        });
    }

    public function dashboardCards(): array
    {
        return [[
            'key' => 'operations-open', 'label' => 'Open tasks', 'icon' => 'bi-list-check', 'permission' => 'operations.task.view', 'route' => '/operations/tasks',
            'resolve' => static fn (): int => (new OperationalTaskModel())->whereIn('status', OperationalTaskModel::OPEN)->countAllResults(),
        ]];
    }
}
