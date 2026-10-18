<?php

namespace App\Database\Seeds;

use App\Models\PlanModuleModel;
use App\Models\SubscriptionPlanModel;
use App\Models\TenantModel;
use App\Modules\Accommodation\Models\RatePlanModel;
use App\Modules\Accommodation\Models\RoomTypeModel;
use App\Modules\Accommodation\Services\AccommodationCatalogService;
use App\Modules\Bookings\Services\PackageService;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Catering\Services\CateringOrderService;
use App\Modules\Catering\Services\MenuService;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Events\Services\EventService;
use App\Modules\Finance\Services\FinanceIntegration;
use App\Modules\Operations\Services\OperationsService;
use App\Modules\Payments\Services\Payments;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Ticketing\Services\TicketOrderService;
use App\Modules\Ticketing\Services\TicketTypeService;
use App\Modules\Users\Models\UserModel;
use App\Platform\Services\PromotionService;
use App\Platform\Services\TenantProvisioningService;
use CodeIgniter\Database\Seeder;

/**
 * Business-module demo data for "Indawo Demo Lodge & Conference Centre":
 * the Leadership Conference 2026 for ABC Leadership Institute — one
 * customer and one primary booking connected to accommodation, catering,
 * an event with tickets, a quotation, an invoice with a 50% deposit and
 * receipt, and generated operations tasks. Also seeds a venue-only
 * organisation that runs on Resources + Bookings + Customers + Finance.
 *
 * Idempotent: each part is skipped when its marker record exists.
 */
class DemoBusinessSeeder extends Seeder
{
    private const MODULES = ['finance', 'payments', 'events', 'ticketing', 'catering', 'operations', 'documents', 'notifications', 'reporting', 'marketplace'];

    public function run(): void
    {
        $tenant = (new TenantModel())->findBySlug(DemoSeeder::SLUG);
        if ($tenant === null) {
            return;
        }
        (new TenantModel())->update($tenant['id'], ['name' => 'Indawo Demo Lodge & Conference Centre']);
        foreach (self::MODULES as $module) {
            if (! service('moduleService')->isEnabled($module, $tenant['id'])) {
                service('moduleService')->enable($tenant['id'], $module, true);
            }
        }
        service('moduleService')->forget($tenant['id']);
        $admin = (new UserModel())->forTenant($tenant['id'])->where('email', 'admin@demolodge.test')->first();
        $tenant = (new TenantModel())->find($tenant['id']);

        service('tenantContext')->runAs($tenant, function () use ($tenant): void {
            $this->configure($tenant['id']);
            $this->catalogue();
            $this->conference($tenant);
        }, $admin);

        $this->promotion($tenant['id']);
        $this->venueOnlyOrganisation();
    }

    private function configure(string $tenantId): void
    {
        $modules = service('moduleService');
        $modules->updateConfiguration($tenantId, 'finance', ['deposit_policy' => 'percentage', 'deposit_value' => 50, 'payment_terms_days' => 14, 'tax_label' => 'VAT', 'default_tax_rate' => 0]);
        $modules->updateConfiguration($tenantId, 'payments', ['bank_details' => ['bank_name' => 'Standard Lesotho Bank', 'account_name' => 'Indawo Demo Lodge (Pty) Ltd', 'account_number' => '9080 0012 3456', 'branch_code' => '060667']]);
    }

    private function catalogue(): void
    {
        $menus = MenuService::make();
        if ($menus->packages() === []) {
            foreach ([
                ['Full breakfast', 'breakfast', 'per_person', 120], ['Morning tea', 'morning_tea', 'per_person', 50], ['Conference lunch', 'lunch', 'per_person', 180],
                ['Afternoon tea', 'afternoon_tea', 'per_person', 50], ['Gala dinner', 'dinner', 'per_person', 250], ['Cocktail platters', 'cocktail', 'per_serving', 95],
            ] as [$name, $meal, $pricing, $price]) {
                $menus->savePackage(['name' => $name, 'meal_type' => $meal, 'pricing_type' => $pricing, 'price' => $price, 'minimum_quantity' => 10, 'active' => true]);
            }
            $menus->saveMenu(['name' => 'Conference lunch buffet', 'meal_type' => 'lunch', 'items' => [
                ['name' => 'Grilled chicken', 'dietary_tags' => ['halal']], ['name' => 'Vegetable lasagne', 'dietary_tags' => ['vegetarian']],
                ['name' => 'Papa with moroho', 'dietary_tags' => ['vegan', 'gluten_free']], ['name' => 'Fresh fruit salad', 'dietary_tags' => ['vegan']],
            ]]);
        }
        if (PackageService::make()->all() === []) {
            // Link components to the real hall and meals so public package requests reserve them.
            $hall = (new \App\Modules\Resources\Models\ResourceModel())->where('name', 'Grand Conference Hall')->first()['id'] ?? null;
            $meal = static fn (string $name) => (new \App\Modules\Catering\Models\MealPackageModel())->where('name', $name)->first()['id'] ?? null;
            PackageService::make()->save(['name' => 'Conference Package', 'package_type' => 'conference', 'pricing_type' => 'per_person', 'price' => 450, 'minimum_quantity' => 20, 'is_public' => true, 'components' => [
                ['component_type' => 'resource', 'description' => 'Conference hall (full day)', 'reference_id' => $hall], ['component_type' => 'meal_package', 'description' => 'Morning tea, lunch and afternoon tea', 'reference_id' => $meal('Conference lunch')],
                ['component_type' => 'equipment', 'description' => 'Projector and PA system'],
            ]]);
            PackageService::make()->save(['name' => 'Wedding Package', 'package_type' => 'wedding', 'pricing_type' => 'per_person', 'price' => 650, 'minimum_quantity' => 50, 'is_public' => true, 'components' => [
                ['component_type' => 'resource', 'description' => 'Hall and garden ceremony area', 'reference_id' => $hall], ['component_type' => 'meal_package', 'description' => 'Three-course dinner', 'reference_id' => $meal('Gala dinner')],
                ['component_type' => 'service', 'description' => 'Decor and setup'],
            ]]);
        }
        $ops = OperationsService::make();
        if ($ops->teams() === []) {
            $facilities = $ops->saveTeam(['name' => 'Facilities', 'color' => '#1f3a5f']);
            $technical = $ops->saveTeam(['name' => 'Technical', 'color' => '#2f6f9f']);
            $kitchen = $ops->saveTeam(['name' => 'Kitchen', 'color' => '#b7791f']);
            $ops->saveTemplate(['name' => 'Conference setup', 'trigger' => 'booking_confirmed', 'tasks' => [
                ['title' => 'Hall setup (theatre style)', 'team_id' => $facilities['id'], 'offset_hours' => -24, 'priority' => 'high', 'steps' => ['Arrange chairs', 'Stage and lectern', 'Signage']],
                ['title' => 'AV setup and sound check', 'team_id' => $technical['id'], 'offset_hours' => -12, 'steps' => ['Set up PA', 'Test microphones', 'Connect projectors']],
                ['title' => 'Prepare delegate rooms', 'team_id' => $facilities['id'], 'offset_hours' => -24],
                ['title' => 'Kitchen preparation', 'team_id' => $kitchen['id'], 'offset_hours' => -6, 'steps' => ['Confirm dietary counts', 'Prep breakfast and tea']],
                ['title' => 'Post-event cleaning', 'team_id' => $facilities['id'], 'offset_hours' => 60],
            ]]);
        }
    }

    private function conference(array $tenant): void
    {
        if (db_connect()->table('bookings')->where('tenant_id', $tenant['id'])->where('title', 'Leadership Conference Package')->countAllResults() > 0) {
            return;
        }
        $maseru = (new BranchModel())->where('is_main', 1)->first();
        $catalog = new AccommodationCatalogService(service('tenantContext'), service('audit'));
        $types = [];
        foreach ([['Conference Standard Room', 'CSTD', 780, 25], ['Conference Deluxe Room', 'CDLX', 1250, 5]] as [$name, $code, $rate, $count]) {
            $type = (new RoomTypeModel())->where('code', $code)->first() ?? $catalog->createRoomType([
                'branch_id' => $maseru['id'], 'name' => $name, 'code' => $code, 'maximum_adults' => 2, 'maximum_children' => 0, 'maximum_occupancy' => 2,
                'base_rate' => $rate, 'currency' => 'LSL', 'minimum_stay_nights' => 1, 'publicly_bookable' => true, 'description' => "{$name} in the conference wing.",
            ]);
            for ($i = 1; $i <= $count; $i++) {
                $catalog->createRoom(['branch_id' => $maseru['id'], 'room_type_id' => $type['id'], 'room_number' => $code[1] . sprintf('%02d', $i), 'floor' => '1', 'status' => 'available']);
            }
            $types[$code] = $type;
        }
        $plan = (new RatePlanModel())->where('code', 'BB')->first();

        // One customer: reuse the institute if the base demo already created it.
        $existing = (new CustomerModel())->where('organisation_name', 'ABC Leadership Institute')->first();
        $customer = $existing ?? (new CustomerService(service('tenantContext'), service('audit')))->create([
            'type' => 'institution', 'name' => 'Lineo Matsoso', 'organisation_name' => 'ABC Leadership Institute', 'email' => 'events@abc-leadership.test',
            'phone' => '+266 2231 4455', 'source' => 'internal',
        ]);
        $hall = (new ResourceModel())->where('code', 'GCH')->first();
        $pa = (new ResourceModel())->where('code', 'PAS')->first();
        $projector = (new ResourceModel())->where('code', 'PRJ')->first();
        $items = [];
        foreach (['2026-11-20', '2026-11-21', '2026-11-22'] as $day) {
            $items[] = ['resource_id' => $hall['id'], 'start' => "{$day} 08:00:00", 'end' => "{$day} 17:00:00", 'description' => 'Grand Conference Hall'];
            $items[] = ['resource_id' => $pa['id'], 'start' => "{$day} 08:00:00", 'end' => "{$day} 17:00:00", 'quantity' => 1];
            $items[] = ['resource_id' => $projector['id'], 'start' => "{$day} 08:00:00", 'end' => "{$day} 17:00:00", 'quantity' => 2];
        }
        $bookings = FinanceIntegration::bookings();
        $booking = $bookings->create(['branch_id' => $maseru['id'], 'customer_id' => $customer['id'], 'title' => 'Leadership Conference Package', 'attendee_count' => 100, 'items' => $items]);
        $bookings->submit($booking['id']);

        $stays = new \App\Modules\Accommodation\Services\StayService(service('tenantContext'), $bookings, new \App\Modules\Accommodation\Services\AccommodationPricingService(), service('audit'));
        $stays->create(['booking_id' => $booking['id'], 'branch_id' => $maseru['id'], 'customer_id' => $customer['id'], 'group_name' => 'ABC delegates',
            'check_in' => '2026-11-20', 'check_out' => '2026-11-22', 'adults' => 60, 'children' => 0, 'rooms' => [
                ['room_type_id' => $types['CSTD']['id'], 'rate_plan_id' => $plan['id'], 'quantity' => 25, 'adults' => 50, 'children' => 0],
                ['room_type_id' => $types['CDLX']['id'], 'rate_plan_id' => $plan['id'], 'quantity' => 5, 'adults' => 10, 'children' => 0],
            ]]);

        $packages = array_column(MenuService::make()->packages(), 'id', 'name');
        $catering = CateringOrderService::make();
        $order = $catering->create(['booking_id' => $booking['id'], 'title' => 'Leadership Conference catering', 'items' => [
            ['meal_package_id' => $packages['Full breakfast'], 'service_date' => '2026-11-21', 'service_time' => '07:30', 'quantity' => 60, 'location' => 'Restaurant'],
            ['meal_package_id' => $packages['Morning tea'], 'service_date' => '2026-11-20', 'service_time' => '10:30', 'quantity' => 100, 'location' => 'Hall foyer'],
            ['meal_package_id' => $packages['Conference lunch'], 'service_date' => '2026-11-20', 'service_time' => '13:00', 'quantity' => 100, 'location' => 'Restaurant'],
            ['meal_package_id' => $packages['Gala dinner'], 'service_date' => '2026-11-20', 'service_time' => '18:30', 'quantity' => 60, 'location' => 'Restaurant'],
        ], 'dietary_requirements' => [['requirement' => 'vegetarian', 'quantity' => 12], ['requirement' => 'halal', 'quantity' => 8], ['requirement' => 'allergy', 'quantity' => 1, 'notes' => 'Peanuts']]]);
        $catering->transition($order['id'], 'confirmed');

        $events = EventService::make();
        $event = $events->create(['name' => 'Leadership Conference 2026', 'summary' => 'Three days of practical leadership for public and private sector managers.',
            'event_type' => 'conference', 'visibility' => 'public', 'starts_at' => '2026-11-20 08:00', 'ends_at' => '2026-11-22 17:00', 'booking_id' => $booking['id'],
            'venue_name' => 'Grand Conference Hall', 'city' => 'Maseru', 'capacity' => 150]);
        $keynote = $events->saveSpeaker($event['id'], ['name' => 'Dr. Palesa Mokoena', 'title' => 'Keynote speaker', 'organisation' => 'ABC Leadership Institute']);
        foreach ([['09:00', '09:30', 'Opening', 'ceremony'], ['09:30', '10:30', 'Keynote: Leading through change', 'keynote'], ['10:30', '11:00', 'Tea', 'break'], ['11:00', '12:30', 'Breakout sessions', 'workshop'], ['13:00', '14:00', 'Lunch', 'meal']] as [$from, $to, $title, $type]) {
            $events->saveSession($event['id'], ['title' => $title, 'session_type' => $type, 'starts_at' => "2026-11-20 {$from}", 'ends_at' => "2026-11-20 {$to}", 'room' => 'Grand Conference Hall', 'speaker_ids' => $type === 'keynote' ? [$keynote['id']] : []]);
        }
        $ticketTypes = TicketTypeService::make();
        $ticketTypes->save($event['id'], ['name' => 'General Admission', 'kind' => 'general', 'price' => 350, 'capacity' => 120, 'max_per_order' => 10]);
        $vip = $ticketTypes->save($event['id'], ['name' => 'VIP', 'kind' => 'vip', 'price' => 950, 'capacity' => 30, 'max_per_order' => 4]);
        $events->transition($event['id'], 'registration_open');
        TicketOrderService::make()->create(['event_id' => $event['id'], 'customer_id' => $customer['id'], 'items' => [['ticket_type_id' => $vip['id'], 'quantity' => 2]], 'payment' => ['provider' => 'cash']]);

        // Quotation → acceptance → invoice → 50% deposit (confirms the booking and generates tasks).
        $quotations = FinanceIntegration::quotations();
        $quote = $quotations->create(['booking_id' => $booking['id'], 'notes' => 'Includes accommodation, catering and AV for 20–22 November 2026.']);
        $quotations->send($quote['id']);
        $accepted = $quotations->accept($quote['id'], 'Customer: ' . $customer['name'] . ' <' . ($customer['email'] ?? '') . '>');
        $invoice = FinanceIntegration::invoices()->find($accepted['invoice_id']);
        Payments::service()->record(['invoice_id' => $invoice['id'], 'provider' => 'bank_transfer', 'amount' => $invoice['deposit_amount'], 'external_reference' => 'ABC-DEPOSIT-001']);
    }

    private function promotion(string $tenantId): void
    {
        if (db_connect()->table('marketplace_promotions')->where('tenant_id', $tenantId)->countAllResults() > 0) {
            return;
        }
        (new PromotionService())->save(['tenant_id' => $tenantId, 'title' => 'Homepage spotlight — Q4', 'promotion_type' => 'featured_tenant', 'status' => 'active', 'priority' => 10,
            'starts_at' => date('Y-m-d 00:00:00'), 'ends_at' => '2026-12-31 23:59:59', 'price' => 150, 'currency' => 'USD', 'billing_reference' => 'PROMO-2026-001', 'payment_status' => 'paid']);
    }

    /** Module independence: a venue that only uses Resources, Bookings, Customers and Finance. */
    private function venueOnlyOrganisation(): void
    {
        if ((new TenantModel())->findBySlug('maseru-civic-hall') !== null) {
            return;
        }
        $plan = (new SubscriptionPlanModel())->where('code', 'venue')->first();
        if ($plan === null) {
            $planId = (new SubscriptionPlanModel())->create(['code' => 'venue', 'name' => 'Venue', 'description' => 'Venue hire with bookings and invoicing.', 'price_monthly' => 19, 'price_yearly' => 190,
                'currency' => 'USD', 'trial_days' => 14, 'max_users' => 5, 'max_branches' => 1, 'is_public' => 1, 'is_active' => 1, 'sort_order' => 0]);
            foreach (['customers', 'resources', 'bookings', 'finance'] as $module) {
                (new PlanModuleModel())->insert(['plan_id' => $planId, 'module_key' => $module]);
            }
            $plan = (new SubscriptionPlanModel())->find($planId);
        }
        $result = (new TenantProvisioningService(service('subscriptionService'), service('moduleService'), service('tenantContext'), service('audit')))->provision([
            'name' => 'Maseru Civic Hall', 'slug' => 'maseru-civic-hall', 'email' => 'bookings@civichall.test', 'country' => 'LS', 'currency' => 'LSL', 'timezone' => 'Africa/Maseru',
            'plan_id' => $plan['id'], 'trial_days' => 0, 'branch_name' => 'Civic Hall',
            'admin' => ['name' => 'Retselisitsoe Lebona', 'email' => 'admin@civichall.test', 'password' => DemoSeeder::PASSWORD],
        ]);
        service('tenantContext')->runAs($result['tenant'], static function (): void {
            $type = db_connect()->table('resource_types')->where('tenant_id', service('tenantContext')->requireTenantId())->where('default_booking_mode', 'hourly')->get()->getRowArray();
            $branch = (new BranchModel())->first();
            if ($type !== null) {
                (new \App\Modules\Resources\Services\ResourceService(service('tenantContext'), service('audit')))->create([
                    'branch_id' => $branch['id'], 'resource_type_id' => $type['id'], 'name' => 'Main Civic Hall', 'code' => 'MCH', 'booking_mode' => 'hourly',
                    'capacity' => 400, 'quantity' => 1, 'price' => 450, 'currency' => 'LSL', 'publicly_bookable' => true,
                ]);
            }
        });
    }
}
