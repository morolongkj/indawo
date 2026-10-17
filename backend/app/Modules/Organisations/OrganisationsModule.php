<?php

namespace App\Modules\Organisations;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

final class OrganisationsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'organisations';
    }

    public function name(): string
    {
        return 'Organisation';
    }

    public function description(): string
    {
        return 'Organisation profile, contact details and branding.';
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
        return 'bi-building';
    }

    public function sortOrder(): int
    {
        return 1;
    }

    public function permissions(): array
    {
        return [
            'organisation.view'     => 'View organisation profile',
            'organisation.update'   => 'Update organisation profile',
            'organisation.branding' => 'Manage branding (logo, colours, banner)',
        ];
    }

    public function features(): array
    {
        return [
            'custom_branding' => ['name' => 'Custom branding', 'description' => 'Use your own colours and banner on public pages.', 'default' => true],
        ];
    }

    public function settingsSections(): array
    {
        return [
            ['key' => 'general', 'label' => 'General', 'icon' => 'bi-building', 'route' => '/settings/general', 'permission' => 'organisation.view', 'order' => 10],
            ['key' => 'branding', 'label' => 'Branding', 'icon' => 'bi-palette', 'route' => '/settings/branding', 'permission' => 'organisation.branding', 'order' => 20],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('organisation', ['namespace' => 'App\Modules\Organisations\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'OrganisationController::show', ['filter' => 'permission:organisation.view']);
            $routes->put('', 'OrganisationController::update', ['filter' => 'permission:organisation.update']);
            $routes->put('branding', 'OrganisationController::updateBranding', ['filter' => 'permission:organisation.branding']);
            $routes->post('logo', 'OrganisationController::uploadLogo', ['filter' => 'permission:organisation.branding']);
        });
    }

    public function publicRoutes(RouteCollection $routes): void
    {
        $routes->get('(:segment)/profile', '\App\Modules\Organisations\Controllers\PublicOrganisationController::show');
    }
}
