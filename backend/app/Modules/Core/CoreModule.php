<?php

namespace App\Modules\Core;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/**
 * Platform kernel as seen by a tenant: dashboard, module activation,
 * feature flags, subscription view and audit log.
 */
final class CoreModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'core';
    }

    public function name(): string
    {
        return 'Core';
    }

    public function description(): string
    {
        return 'Dashboard, module management, subscription and audit trail.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function icon(): string
    {
        return 'bi-speedometer2';
    }

    public function sortOrder(): int
    {
        return 0;
    }

    public function permissions(): array
    {
        return [
            'dashboard.view'    => 'View the dashboard',
            'module.view'       => 'View modules',
            'module.manage'     => 'Enable, disable and configure modules',
            'feature.manage'    => 'Change feature settings',
            'subscription.view' => 'View subscription, limits and usage',
            'audit.view'        => 'View the audit log',
        ];
    }

    public function features(): array
    {
        return [
            'api_access' => ['name' => 'API access', 'description' => 'Allow integrations to use the Indawo API.'],
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'route' => '/dashboard', 'permission' => 'dashboard.view', 'section' => 'Overview', 'order' => 0],
        ];
    }

    public function settingsSections(): array
    {
        return [
            ['key' => 'modules', 'label' => 'Modules', 'icon' => 'bi-puzzle', 'route' => '/settings/modules', 'permission' => 'module.view', 'order' => 90],
            ['key' => 'features', 'label' => 'Features', 'icon' => 'bi-toggles', 'route' => '/settings/features', 'permission' => 'feature.manage', 'order' => 91],
            ['key' => 'subscription', 'label' => 'Subscription', 'icon' => 'bi-credit-card', 'route' => '/settings/subscription', 'permission' => 'subscription.view', 'order' => 95],
            ['key' => 'audit-log', 'label' => 'Audit log', 'icon' => 'bi-journal-text', 'route' => '/settings/audit-log', 'permission' => 'audit.view', 'order' => 99],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('', ['namespace' => 'App\Modules\Core\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('dashboard', 'DashboardController::index', ['filter' => 'permission:dashboard.view']);

            $routes->get('modules', 'ModulesController::index', ['filter' => 'permission:module.view']);
            $routes->post('modules/(:segment)/enable', 'ModulesController::enable/$1', ['filter' => 'permission:module.manage']);
            $routes->post('modules/(:segment)/disable', 'ModulesController::disable/$1', ['filter' => 'permission:module.manage']);
            $routes->put('modules/(:segment)/configuration', 'ModulesController::configure/$1', ['filter' => 'permission:module.manage']);

            $routes->get('features', 'FeaturesController::index', ['filter' => 'permission:feature.manage,module.view']);
            $routes->put('features/(:segment)', 'FeaturesController::update/$1', ['filter' => 'permission:feature.manage']);

            $routes->get('subscription', 'SubscriptionController::index', ['filter' => 'permission:subscription.view']);
            $routes->get('subscription/plans', 'SubscriptionController::plans', ['filter' => 'permission:subscription.view']);

            $routes->get('audit-logs', 'AuditController::index', ['filter' => 'permission:audit.view']);
        });
    }
}
