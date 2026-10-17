<?php

namespace App\Modules\Notifications;

use App\Core\Modules\ModuleDefinition;
use CodeIgniter\Router\RouteCollection;

/** Central notifications: in-app inbox, branded email templates and communication history. */
final class NotificationsModule extends ModuleDefinition
{
    public function key(): string
    {
        return 'notifications';
    }

    public function name(): string
    {
        return 'Notifications';
    }

    public function description(): string
    {
        return 'In-app and email notifications, editable templates and communication history.';
    }

    public function dependencies(): array
    {
        return ['core'];
    }

    public function icon(): string
    {
        return 'bi-bell';
    }

    public function sortOrder(): int
    {
        return 22;
    }

    public function permissions(): array
    {
        return [
            'notification.view' => 'View communication history',
            'notification.settings' => 'Manage notification settings and templates',
        ];
    }

    public function features(): array
    {
        return [
            'email_notifications' => ['name' => 'Email notifications', 'description' => 'Send branded emails to customers and staff.', 'default' => true],
        ];
    }

    public function settingsSections(): array
    {
        return [['key' => 'notifications', 'label' => 'Notifications', 'icon' => 'bi-bell', 'route' => '/settings/notifications', 'permission' => 'notification.settings', 'order' => 55]];
    }

    public function defaultConfiguration(): array
    {
        return ['disabled_events' => [], 'customer_channels' => ['email'], 'staff_email' => false];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->group('notifications', ['namespace' => 'App\Modules\Notifications\Controllers'], static function (RouteCollection $routes): void {
            $routes->get('', 'NotificationsController::inbox');
            $routes->post('read', 'NotificationsController::markRead');
            $routes->post('(:uuid)/read', 'NotificationsController::markRead/$1');
            $routes->get('templates', 'NotificationsController::templates', ['filter' => 'permission:notification.settings']);
            $routes->put('templates', 'NotificationsController::saveTemplate', ['filter' => 'permission:notification.settings']);
            $routes->get('history', 'NotificationsController::history', ['filter' => 'permission:notification.view']);
            $routes->get('settings', 'NotificationsController::settings', ['filter' => 'permission:notification.settings']);
            $routes->put('settings', 'NotificationsController::updateSettings', ['filter' => 'permission:notification.settings']);
        });
    }

    public function portalRoutes(RouteCollection $routes): void
    {
        $routes->get('notifications', '\App\Modules\Notifications\Controllers\NotificationsController::inbox');
        $routes->post('notifications/read', '\App\Modules\Notifications\Controllers\NotificationsController::markRead');
    }
}
