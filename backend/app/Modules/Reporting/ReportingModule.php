<?php

namespace App\Modules\Reporting;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Module-aware operational, hospitality and financial reports with CSV/PDF export. */
final class ReportingModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'reporting';
    }

    public function name(): string
    {
        return 'Reporting';
    }

    public function description(): string
    {
        return 'Booking, occupancy, finance, event, ticketing, catering and housekeeping reports.';
    }

    public function dependencies(): array
    {
        return ['core'];
    }

    public function icon(): string
    {
        return 'bi-bar-chart-line';
    }

    public function sortOrder(): int
    {
        return 30;
    }

    public function permissions(): array
    {
        return [
            'report.view' => 'View reports',
            'report.export' => 'Export reports (CSV/PDF)',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'reports', 'label' => 'Reports', 'icon' => 'bi-bar-chart-line', 'route' => '/reports', 'permission' => 'report.view', 'section' => 'Insights', 'order' => 90],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('reports', '\App\Modules\Reporting\Controllers\ReportsController::index', ['filter' => 'permission:report.view']);
        $routes->get('reports/(:segment)', '\App\Modules\Reporting\Controllers\ReportsController::show/$1', ['filter' => 'permission:report.view']);
        $routes->get('reports/(:segment)/export', '\App\Modules\Reporting\Controllers\ReportsController::export/$1', ['filter' => 'permission:report.export']);
    }
}
