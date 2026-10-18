<?php

namespace App\Modules\Documents;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Private, permission-checked document storage attached to customers, bookings, events and finance records. */
final class DocumentsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'documents';
    }

    public function name(): string
    {
        return 'Documents';
    }

    public function description(): string
    {
        return 'Secure contracts, IDs, guest lists, permits and other files attached to records.';
    }

    public function dependencies(): array
    {
        return ['customers'];
    }

    public function icon(): string
    {
        return 'bi-folder2-open';
    }

    public function sortOrder(): int
    {
        return 21;
    }

    public function permissions(): array
    {
        return [
            'document.view' => 'View and download documents',
            'document.upload' => 'Upload and edit documents',
            'document.delete' => 'Delete documents',
        ];
    }

    public function navigation(): array
    {
        return [
            ['key' => 'documents', 'label' => 'Documents', 'icon' => 'bi-folder2-open', 'route' => '/documents', 'permission' => 'document.view', 'section' => 'Operations', 'order' => 68],
        ];
    }

    public function defaultConfiguration(): array
    {
        return ['max_upload_kb' => 10240];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('documents', ['namespace' => 'App\Modules\Documents\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'DocumentsController::index', ['filter' => 'permission:document.view']);
            $routes->post('', 'DocumentsController::upload', ['filter' => 'permission:document.upload']);
            $routes->get('owners', 'DocumentsController::owners', ['filter' => 'permission:document.upload']);
            $routes->put('(:uuid)', 'DocumentsController::update/$1', ['filter' => 'permission:document.upload']);
            $routes->get('(:uuid)/download', 'DocumentsController::file/$1', ['filter' => 'permission:document.view']);
            $routes->delete('(:uuid)', 'DocumentsController::delete/$1', ['filter' => 'permission:document.delete']);
        });
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('documents', '\App\Modules\Documents\Controllers\DocumentsController::portalIndex');
        $routes->post('documents', '\App\Modules\Documents\Controllers\DocumentsController::portalUpload');
        $routes->get('documents/(:uuid)/download', '\App\Modules\Documents\Controllers\DocumentsController::portalDownload/$1');
    }
}
