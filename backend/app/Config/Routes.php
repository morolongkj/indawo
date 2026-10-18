<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->setAutoRoute(false);
$routes->addPlaceholder('uuid', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');

$routes->get('/', static fn () => service('response')->setJSON(['name' => 'Indawo API', 'version' => 'v1']));

// Preflight requests are answered by the CORS filter.
$routes->options('api/(:any)', static fn () => service('response')->setStatusCode(204));

$routes->group('api/v1', static function (RouteCollection $routes): void {
    $routes->get('health', static fn () => service('response')->setJSON(['success' => true, 'message' => 'ok', 'data' => ['time' => date(DATE_ATOM)], 'errors' => []]));

    // Cross-tenant marketplace discovery. The service includes only opted-in,
    // operational tenants and public resources from enabled modules.
    $routes->get('public/home', '\App\Modules\Marketplace\Controllers\PublicMarketplaceController::home', ['filter' => 'throttle:public']);
    $routes->get('public/domains/resolve', '\App\Modules\Organisations\Controllers\DomainsController::resolve', ['filter' => 'throttle:public']);
    $routes->get('public/search', '\App\Modules\Marketplace\Controllers\PublicMarketplaceController::search', ['filter' => 'throttle:public']);
    $routes->post('public/adverts/impressions', '\App\Modules\Marketplace\Controllers\PublicMarketplaceController::impressions', ['filter' => 'throttle:public']);
    $routes->get('public/adverts/(:uuid)/click', '\App\Modules\Marketplace\Controllers\PublicMarketplaceController::click/$1', ['filter' => 'throttle:public']);

    // ---- Authentication (tenant users) ----------------------------------
    $routes->group('auth', ['namespace' => 'App\Auth\Controllers'], static function (RouteCollection $routes): void {
        $routes->post('login', 'AuthController::login', ['filter' => 'throttle:auth']);
        $routes->post('register', 'AuthController::register', ['filter' => 'throttle:auth']);
        $routes->post('refresh', 'AuthController::refresh', ['filter' => 'throttle:auth']);
        $routes->post('logout', 'AuthController::logout');
        $routes->get('me', 'AuthController::me', ['filter' => ['auth']]);
        $routes->post('change-password', 'AuthController::changePassword', ['filter' => ['auth', 'throttle:auth']]);

        $routes->post('platform/login', 'AuthController::platformLogin', ['filter' => 'throttle:auth']);
        $routes->get('platform/me', 'AuthController::platformMe', ['filter' => 'platform']);
    });

    // ---- SaaS super admin ----------------------------------------------
    // User manuals (PDF). Staff: any signed-in user of an organisation; the
    // service limits role manuals to the user's own roles unless they manage roles.
    $routes->get('help/manuals', '\App\Controllers\HelpController::manuals', ['filter' => ['auth', 'tenant']]);
    $routes->get('help/manuals/mine', '\App\Controllers\HelpController::myManual', ['filter' => ['auth', 'tenant']]);
    $routes->get('help/manuals/(:segment)', '\App\Controllers\HelpController::roleManual/$1', ['filter' => ['auth', 'tenant']]);
    $routes->get('platform/help/manual', '\App\Controllers\HelpController::platformManual', ['filter' => 'platform']);
    $routes->get('portal/help/manual', '\App\Controllers\HelpController::customerManual', ['filter' => 'customer']);

    $routes->group('platform', ['namespace' => 'App\Platform\Controllers', 'filter' => 'platform'], static function (RouteCollection $routes): void {
        $routes->get('dashboard', 'DashboardController::index');

        $routes->get('tenants', 'TenantsController::index');
        $routes->post('tenants', 'TenantsController::create');
        $routes->get('tenants/(:uuid)', 'TenantsController::show/$1');
        $routes->put('tenants/(:uuid)', 'TenantsController::update/$1');
        $routes->post('tenants/(:uuid)/status', 'TenantsController::changeStatus/$1');
        $routes->post('tenants/(:uuid)/subscription', 'TenantsController::changeSubscription/$1');
        $routes->put('tenants/(:uuid)/limits', 'TenantsController::updateLimits/$1');
        $routes->get('tenants/(:uuid)/modules', 'TenantsController::modules/$1');
        $routes->post('tenants/(:uuid)/modules/(:segment)/enable', 'TenantsController::enableModule/$1/$2');
        $routes->post('tenants/(:uuid)/modules/(:segment)/disable', 'TenantsController::disableModule/$1/$2');

        $routes->get('plans', 'PlansController::index');
        $routes->post('plans', 'PlansController::create');
        $routes->get('plans/(:uuid)', 'PlansController::show/$1');
        $routes->put('plans/(:uuid)', 'PlansController::update/$1');
        $routes->delete('plans/(:uuid)', 'PlansController::delete/$1');

        $routes->get('modules', 'ModulesController::index');
        $routes->put('modules/(:segment)', 'ModulesController::update/$1');
        $routes->get('features', 'ModulesController::features');

        $routes->get('audit-logs', 'AuditController::index');

        $routes->get('adverts', 'AdvertsController::index');
        $routes->post('adverts', 'AdvertsController::create');
        $routes->put('adverts/(:uuid)', 'AdvertsController::update/$1');
        $routes->post('adverts/(:uuid)/image', 'AdvertsController::uploadImage/$1');
        $routes->delete('adverts/(:uuid)', 'AdvertsController::delete/$1');

        $routes->get('promotions', 'MonetisationController::promotions');
        $routes->post('promotions', 'MonetisationController::savePromotion');
        $routes->put('promotions/(:uuid)', 'MonetisationController::savePromotion/$1');
        $routes->delete('promotions/(:uuid)', 'MonetisationController::deletePromotion/$1');
        $routes->get('commissions', 'MonetisationController::commissions');
        $routes->post('commissions/settle', 'MonetisationController::settleCommissions');
        $routes->post('commissions/(:uuid)/waive', 'MonetisationController::waiveCommission/$1');
        $routes->get('tenants/(:uuid)/subscription-payments', 'MonetisationController::subscriptionPayments/$1');
        $routes->post('tenants/(:uuid)/subscription-payments', 'MonetisationController::recordSubscriptionPayment/$1');

        $routes->get('settings', 'SettingsController::index');
        $routes->put('settings', 'SettingsController::update');
    });
});

// ---- Tenant modules --------------------------------------------------------
// Each module's manifest registers its own routes; the registry wraps them in
// auth + tenant status + module:<key> filters (see ModuleRegistry).
service('moduleRegistry')->registerRoutes($routes);
