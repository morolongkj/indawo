<?php

namespace App\Database\Seeds;

use App\Auth\Services\AuthService;
use App\Models\PlanFeatureModel;
use App\Models\PlanModuleModel;
use App\Models\PlatformAdminModel;
use App\Models\PlatformSettingModel;
use App\Models\SubscriptionPlanModel;
use CodeIgniter\Database\Seeder;

/**
 * Platform baseline: module registry, settings, the three starting plans and
 * a development super admin. Plans are only seeded here — afterwards they are
 * managed entirely from the Super Admin UI.
 */
class PlatformSeeder extends Seeder
{
    public const ADMIN_EMAIL    = 'admin@indawo.test';
    public const ADMIN_PASSWORD = 'IndawoAdmin!2026';

    public function run(): void
    {
        service('moduleRegistry')->sync();

        $settings = new PlatformSettingModel();
        foreach (PlatformSettingModel::DEFAULTS as $key => $value) {
            if ($settings->find($key) === null) {
                $settings->put($key, $value);
            }
        }

        $plans = [
            [
                'code' => 'starter', 'name' => 'Starter', 'sort_order' => 1,
                'description'   => 'Resources, bookings and customers for a single venue.',
                'price_monthly' => 29, 'price_yearly' => 290, 'currency' => 'USD', 'trial_days' => 14,
                'max_users' => 5, 'max_branches' => 1, 'max_storage_mb' => 1024, 'max_monthly_transactions' => 500,
                'modules'  => ['customers', 'resources', 'bookings', 'reporting'],
                'features' => ['public_booking' => true, 'guest_checkout' => true],
            ],
            [
                'code' => 'professional', 'name' => 'Professional', 'sort_order' => 2,
                'description'   => 'Everything in Starter plus accommodation, events, catering and finance.',
                'price_monthly' => 79, 'price_yearly' => 790, 'currency' => 'USD', 'trial_days' => 14,
                'max_users' => 25, 'max_branches' => 3, 'max_storage_mb' => 10240, 'max_monthly_transactions' => 5000,
                'modules'  => ['customers', 'resources', 'bookings', 'reporting', 'accommodation', 'housekeeping', 'events', 'catering', 'finance', 'payments', 'documents', 'notifications'],
                'features' => ['public_booking' => true, 'guest_checkout' => true, 'custom_branding' => true, 'custom_domains' => true, 'automatic_invoices' => true, 'email_notifications' => true],
            ],
            [
                'code' => 'enterprise', 'name' => 'Enterprise', 'sort_order' => 3,
                'description'   => 'All modules, multiple branches, ticketing, operations, marketplace and API access.',
                'price_monthly' => 199, 'price_yearly' => 1990, 'currency' => 'USD', 'trial_days' => 30,
                'max_users' => null, 'max_branches' => null, 'max_storage_mb' => 102400, 'max_monthly_transactions' => null,
                'modules'  => array_values(array_filter(
                    array_keys(service('moduleRegistry')->all()),
                    static fn ($k) => ! service('moduleRegistry')->get($k)->isCore(),
                )),
                'features' => [
                    'public_booking' => true, 'guest_checkout' => true, 'recurring_bookings' => true, 'custom_branding' => true, 'custom_domains' => true,
                    'automatic_invoices' => true, 'email_notifications' => true, 'api_access' => true, 'ticket_refunds' => true,
                    'online_payments' => true, 'early_checkin' => true, 'late_checkout' => true,
                ],
            ],
        ];

        $planModel = new SubscriptionPlanModel();
        foreach ($plans as $plan) {
            if ($planModel->where('code', $plan['code'])->first() !== null) {
                continue;
            }
            $modules  = $plan['modules'];
            $features = $plan['features'];
            unset($plan['modules'], $plan['features']);

            $planId = (new SubscriptionPlanModel())->create($plan + ['is_public' => 1, 'is_active' => 1]);
            foreach ($modules as $key) {
                (new PlanModuleModel())->insert(['plan_id' => $planId, 'module_key' => $key]);
            }
            foreach ($features as $key => $enabled) {
                (new PlanFeatureModel())->insert(['plan_id' => $planId, 'feature_key' => $key, 'enabled' => $enabled ? 1 : 0]);
            }
        }

        // Never create a well-known admin account in production:
        // use `php spark indawo:admin` instead.
        $admins = new PlatformAdminModel();
        if (ENVIRONMENT !== 'production' && $admins->where('email', self::ADMIN_EMAIL)->first() === null) {
            $admins->create([
                'name'          => 'Platform Admin',
                'email'         => self::ADMIN_EMAIL,
                'password_hash' => AuthService::hashPassword(self::ADMIN_PASSWORD),
                'is_active'     => 1,
            ]);
        }
    }
}
