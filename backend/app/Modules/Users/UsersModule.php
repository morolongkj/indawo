<?php

namespace App\Modules\Users;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Users\Models\UserModel;
use CodeIgniter\Router\RouteCollection;

final class UsersModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'users';
    }

    public function name(): string
    {
        return 'Users & Roles';
    }

    public function description(): string
    {
        return 'Staff accounts, roles, permissions and branch access.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function dependencies(): array
    {
        return ['core'];
    }

    public function icon(): string
    {
        return 'bi-people';
    }

    public function sortOrder(): int
    {
        return 3;
    }

    public function permissions(): array
    {
        return [
            'user.view'   => 'View users',
            'user.create' => 'Invite / create users',
            'user.update' => 'Update users, their roles and branch access',
            'user.delete' => 'Delete users',
            'role.view'   => 'View roles and permissions',
            'role.manage' => 'Create and edit roles',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'users', 'label' => 'Users', 'icon' => 'bi-people', 'route' => '/users', 'permission' => 'user.view', 'section' => 'Administration', 'order' => 85],
            ['key' => 'roles', 'label' => 'Roles & permissions', 'icon' => 'bi-shield-lock', 'route' => '/roles', 'permission' => 'role.view', 'section' => 'Administration', 'order' => 86],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('', ['namespace' => 'App\Modules\Users\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('users', 'UsersController::index', ['filter' => 'permission:user.view']);
            $routes->post('users', 'UsersController::create', ['filter' => 'permission:user.create']);
            $routes->get('users/(:uuid)', 'UsersController::show/$1', ['filter' => 'permission:user.view']);
            $routes->put('users/(:uuid)', 'UsersController::update/$1', ['filter' => 'permission:user.update']);
            $routes->delete('users/(:uuid)', 'UsersController::delete/$1', ['filter' => 'permission:user.delete']);

            $routes->get('roles', 'RolesController::index', ['filter' => 'permission:role.view,user.view']);
            $routes->post('roles', 'RolesController::create', ['filter' => 'permission:role.manage']);
            $routes->get('roles/(:uuid)', 'RolesController::show/$1', ['filter' => 'permission:role.view']);
            $routes->put('roles/(:uuid)', 'RolesController::update/$1', ['filter' => 'permission:role.manage']);
            $routes->delete('roles/(:uuid)', 'RolesController::delete/$1', ['filter' => 'permission:role.manage']);

            $routes->get('permissions', 'RolesController::permissions', ['filter' => 'permission:role.view']);
        });
    }

    public function usageCounters(): array
    {
        return ['users' => static fn (): int => (new UserModel())->countAllResults()];
    }

    public function dashboardCards(): array
    {
        return [[
            'key'        => 'users',
            'label'      => 'Active users',
            'icon'       => 'bi-people',
            'permission' => 'user.view',
            'route'      => '/users',
            'resolve'    => static fn (): int => (new UserModel())->where('status', 'active')->countAllResults(),
        ]];
    }
}
