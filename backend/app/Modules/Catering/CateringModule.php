<?php

namespace App\Modules\Catering;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Catering\Models\CateringOrderItemModel;
use App\Modules\Catering\Models\CateringOrderModel;
use App\Modules\Catering\Services\CateringLineProvider;
use CodeIgniter\Router\RouteCollection;

/** Menus, meal packages, catering orders, dietary requirements and the kitchen schedule. */
final class CateringModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'catering';
    }

    public function name(): string
    {
        return 'Catering';
    }

    public function description(): string
    {
        return 'Menus, meal packages, catering orders, dietary requirements and the kitchen schedule.';
    }

    public function dependencies(): array
    {
        return ['bookings'];
    }

    public function icon(): string
    {
        return 'bi-cup-hot';
    }

    public function sortOrder(): int
    {
        return 17;
    }

    public function permissions(): array
    {
        return [
            'catering.view' => 'View catering',
            'catering.manage' => 'Manage menus, packages and orders',
            'catering.kitchen' => 'Use the kitchen schedule',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'catering', 'label' => 'Catering', 'icon' => 'bi-cup-hot', 'route' => '/catering', 'permission' => 'catering.view', 'section' => 'Hospitality', 'order' => 60],
            ['key' => 'kitchen', 'label' => 'Kitchen schedule', 'icon' => 'bi-fire', 'route' => '/catering/kitchen', 'permission' => 'catering.kitchen', 'section' => 'Hospitality', 'order' => 61],
        ];
    }

    public function extensions(): array
    {
        return ['finance.booking_lines' => [CateringLineProvider::class]];
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->get('(:segment)/catering/packages', '\App\Modules\Catering\Controllers\PublicCateringController::packages');
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('catering', ['namespace' => 'App\Modules\Catering\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('menus', 'CateringController::menus', ['filter' => 'permission:catering.view']);
            $routes->post('menus', 'CateringController::saveMenu', ['filter' => 'permission:catering.manage']);
            $routes->put('menus/(:uuid)', 'CateringController::saveMenu/$1', ['filter' => 'permission:catering.manage']);
            $routes->get('packages', 'CateringController::packages', ['filter' => 'permission:catering.view']);
            $routes->post('packages', 'CateringController::savePackage', ['filter' => 'permission:catering.manage']);
            $routes->put('packages/(:uuid)', 'CateringController::savePackage/$1', ['filter' => 'permission:catering.manage']);
            $routes->get('orders', 'CateringController::orders', ['filter' => 'permission:catering.view']);
            $routes->post('orders', 'CateringController::createOrder', ['filter' => 'permission:catering.manage']);
            $routes->get('orders/(:uuid)', 'CateringController::order/$1', ['filter' => 'permission:catering.view']);
            $routes->put('orders/(:uuid)', 'CateringController::updateOrder/$1', ['filter' => 'permission:catering.manage']);
            $routes->post('orders/(:uuid)/(confirm|start|complete|cancel|reopen)', 'CateringController::transition/$1/$2', ['filter' => 'permission:catering.manage']);
            $routes->post('orders/(:uuid)/invoice', 'CateringController::invoice/$1', ['filter' => 'permission:finance.invoice.create']);
            $routes->get('kitchen', 'CateringController::kitchen', ['filter' => 'permission:catering.kitchen']);
            $routes->put('kitchen/items/(:uuid)', 'CateringController::itemStatus/$1', ['filter' => 'permission:catering.kitchen']);
        });
    }

    public function dashboardCards(): array
    {
        return [[
            'key' => 'catering-today', 'label' => "Today's meals", 'icon' => 'bi-cup-hot', 'permission' => 'catering.view', 'route' => '/catering/kitchen',
            'resolve' => static function (): int {
                $orders = array_column((new CateringOrderModel())->select('id')->whereIn('status', CateringOrderModel::COMMITTED)->findAll(), 'id');

                return $orders === [] ? 0 : (int) array_sum(array_column((new CateringOrderItemModel())->select('quantity')->whereIn('order_id', $orders)
                    ->where('service_date', date('Y-m-d'))->where('status !=', 'cancelled')->findAll(), 'quantity'));
            },
        ]];
    }
}
