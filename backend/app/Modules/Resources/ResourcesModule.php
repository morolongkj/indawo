<?php

namespace App\Modules\Resources;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Resources\Models\ClosureModel;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Services\ResourceTypeService;
use CodeIgniter\Router\RouteCollection;

/**
 * Generic resource engine: halls, rooms, equipment, vehicles, grounds …
 * Owns the availability engine and the "resources.occupancy" extension point
 * that booking-type modules plug into.
 */
final class ResourcesModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'resources';
    }

    public function name(): string
    {
        return 'Resources';
    }

    public function description(): string
    {
        return 'Bookable venues, rooms, equipment and their availability.';
    }

    public function dependencies(): array
    {
        return ['branches'];
    }

    public function icon(): string
    {
        return 'bi-box-seam';
    }

    public function sortOrder(): int
    {
        return 11;
    }

    public function permissions(): array
    {
        return [
            'resource.view'                => 'View resources, availability and the resource calendar',
            'resource.manage'              => 'Create and edit resources, resource types, amenities and pricing',
            'resource.availability.manage' => 'Manage blackouts, closures and maintenance',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'resources', 'label' => 'Resources', 'icon' => 'bi-box-seam', 'route' => '/resources', 'permission' => 'resource.view', 'section' => 'Operations', 'order' => 64],
            ['key' => 'resource-calendar', 'label' => 'Resource calendar', 'icon' => 'bi-calendar-week', 'route' => '/resources/calendar', 'permission' => 'resource.view', 'section' => 'Operations', 'order' => 65],
        ];
    }

    public function settingsSections(): array
    {
        return [
            ['key' => 'resource-types', 'label' => 'Resource types', 'icon' => 'bi-diagram-2', 'route' => '/settings/resource-types', 'permission' => 'resource.manage', 'order' => 40],
            ['key' => 'amenities', 'label' => 'Amenities', 'icon' => 'bi-stars', 'route' => '/settings/amenities', 'permission' => 'resource.manage', 'order' => 41],
        ];
    }

    public function defaultConfiguration(): array
    {
        return ['slot_step_minutes' => 30];
    }

    public function onInstall(string $tenantId): void
    {
        ResourceTypeService::seedDefaults();
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('', ['namespace' => 'App\Modules\Resources\Controllers'], static function (RouteCollection $routes): void {
            $view   = ['filter' => 'permission:resource.view'];
            $manage = ['filter' => 'permission:resource.manage'];
            $closures = ['filter' => 'permission:resource.availability.manage'];

            $routes->get('resource-types', 'ResourceTypesController::index', $view);
            $routes->post('resource-types', 'ResourceTypesController::create', $manage);
            $routes->get('resource-types/(:uuid)', 'ResourceTypesController::show/$1', $view);
            $routes->put('resource-types/(:uuid)', 'ResourceTypesController::update/$1', $manage);
            $routes->delete('resource-types/(:uuid)', 'ResourceTypesController::delete/$1', $manage);

            $routes->get('amenities', 'AmenitiesController::index', $view);
            $routes->post('amenities', 'AmenitiesController::create', $manage);
            $routes->put('amenities/(:uuid)', 'AmenitiesController::update/$1', $manage);
            $routes->delete('amenities/(:uuid)', 'AmenitiesController::delete/$1', $manage);

            $routes->get('resources', 'ResourcesController::index', $view);
            $routes->post('resources', 'ResourcesController::create', $manage);
            $routes->get('resources/(:uuid)', 'ResourcesController::show/$1', $view);
            $routes->put('resources/(:uuid)', 'ResourcesController::update/$1', $manage);
            $routes->delete('resources/(:uuid)', 'ResourcesController::delete/$1', $manage);
            $routes->post('resources/(:uuid)/images', 'ResourcesController::addImage/$1', $manage);
            $routes->put('resources/(:uuid)/images/order', 'ResourcesController::reorderImages/$1', $manage);
            $routes->delete('resources/(:uuid)/images/(:num)', 'ResourcesController::removeImage/$1/$2', $manage);
            $routes->get('resources/(:uuid)/price-rules', 'ResourcesController::priceRules/$1', $view);
            $routes->post('resources/(:uuid)/price-rules', 'ResourcesController::createPriceRule/$1', $manage);
            $routes->put('resource-price-rules/(:uuid)', 'ResourcesController::updatePriceRule/$1', $manage);
            $routes->delete('resource-price-rules/(:uuid)', 'ResourcesController::deletePriceRule/$1', $manage);

            $routes->get('resource-closures', 'ClosuresController::index', $view);
            $routes->post('resource-closures', 'ClosuresController::create', $closures);
            $routes->put('resource-closures/(:uuid)', 'ClosuresController::update/$1', $closures);
            $routes->delete('resource-closures/(:uuid)', 'ClosuresController::delete/$1', $closures);

            $routes->post('availability/check', 'AvailabilityController::check', $view);
            $routes->post('availability/series', 'AvailabilityController::series', $view);
            $routes->get('availability/slots', 'AvailabilityController::slots', $view);
            $routes->post('pricing/quote', 'AvailabilityController::quote', $view);
            $routes->get('resource-calendar', 'AvailabilityController::calendar', $view);
        });
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->get('(:segment)/resources', '\App\Modules\Resources\Controllers\PublicResourcesController::index');
    }

    public function dashboardCards(): array
    {
        return [
            [
                'key' => 'resources', 'label' => 'Active resources', 'icon' => 'bi-box-seam', 'permission' => 'resource.view', 'route' => '/resources',
                'resolve' => static fn (): int => (new ResourceModel())->where('status', 'active')->countAllResults(),
            ],
            [
                'key' => 'closures-today', 'label' => 'Closures today', 'icon' => 'bi-cone-striped', 'permission' => 'resource.view', 'route' => '/resources/calendar',
                'resolve' => static fn (): int => (new ClosureModel())
                    ->where('starts_at <', date('Y-m-d 23:59:59'))->where('ends_at >', date('Y-m-d 00:00:00'))->countAllResults(),
            ],
        ];
    }
}
