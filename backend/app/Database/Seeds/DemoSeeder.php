<?php

namespace App\Database\Seeds;

use App\Auth\Services\AuthService;
use App\Models\SubscriptionPlanModel;
use App\Models\TenantModuleModel;
use App\Models\TenantModel;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Users\Models\RoleModel;
use App\Modules\Users\Models\RolePermissionModel;
use App\Modules\Users\Models\UserBranchModel;
use App\Modules\Users\Models\UserModel;
use App\Modules\Users\Models\UserRoleModel;
use App\Modules\Resources\Models\AmenityModel;
use App\Modules\Resources\Models\ClosureModel;
use App\Modules\Resources\Models\PriceRuleModel;
use App\Modules\Resources\Models\ResourceAmenityModel;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Models\ResourceTypeModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Marketplace\Models\AdvertModel;
use App\Modules\Marketplace\Models\MarketplaceProfileModel;
use App\Modules\Accommodation\Models\{ExtraModel,RateModel,RatePlanModel,RoomModel,RoomTypeModel,StayModel};
use App\Modules\Accommodation\Services\{AccommodationCatalogService,AccommodationPricingService,StayService};
use App\Modules\Housekeeping\Models\{IssueModel,TaskModel};
use App\Modules\Housekeeping\Services\{ChecklistService,RoomStatusService,TaskService};
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Resources\Services\{AvailabilityService,PricingService};
use App\Platform\Services\TenantProvisioningService;
use CodeIgniter\Database\Seeder;

/**
 * Development demo organisation with foundation, resource and customer data.
 * Transactional examples are added by their module seeders as those phases ship.
 */
class DemoSeeder extends Seeder
{
    public const SLUG     = 'indawo-demo-lodge';
    public const PASSWORD = 'DemoLodge!2026';

    public function run(): void
    {
        $existing = (new TenantModel())->findBySlug(self::SLUG);
        if ($existing !== null) {
            $this->upgradeExistingDemo($existing);

            return;
        }

        $enterprise   = (new SubscriptionPlanModel())->where('code', 'enterprise')->first();
        $provisioning = new TenantProvisioningService(service('subscriptionService'), service('moduleService'), service('tenantContext'), service('audit'));

        $result = $provisioning->provision([
            'name'        => 'Indawo Demo Lodge',
            'slug'        => self::SLUG,
            'email'       => 'hello@demolodge.test',
            'phone'       => '+266 2231 0000',
            'country'     => 'LS',
            'currency'    => 'LSL',
            'timezone'    => 'Africa/Maseru',
            'plan_id'     => $enterprise['id'],
            'trial_days'  => 0,
            'branch_name' => 'Maseru Main',
            'admin'       => ['name' => 'Lerato Mokoena', 'email' => 'admin@demolodge.test', 'password' => self::PASSWORD],
        ]);
        $tenant = $result['tenant'];

        (new TenantModel())->update($tenant['id'], [
            'legal_name' => 'Indawo Demo Lodge (Pty) Ltd',
            'website'    => 'https://demolodge.test',
            'address'    => ['line1' => 'Kingsway Road', 'city' => 'Maseru', 'country' => 'LS'],
            'branding'   => [
                'primary_color' => '#1f3a5f', 'secondary_color' => '#c8a96a',
                'tagline'       => 'Conferences, weddings and stays in the Mountain Kingdom.',
                'about'         => 'A lodge and conference venue with two locations in Lesotho.',
            ],
        ]);

        service('tenantContext')->runAs($tenant, static function () {
            $branches = new BranchModel();
            $main     = $branches->where('code', 'MAIN')->first();
            $branches->update($main['id'], ['code' => 'MSU', 'city' => 'Maseru', 'address_line1' => 'Kingsway Road', 'latitude' => -29.3151, 'longitude' => 27.4869]);
            $roma = (new BranchModel())->create([
                'name' => 'Roma Lodge', 'code' => 'ROM', 'city' => 'Roma', 'country' => 'LS', 'timezone' => 'Africa/Maseru', 'latitude' => -29.4469, 'longitude' => 27.7241,
                'is_main' => 0, 'is_active' => 1,
            ]);

            $roles = array_column((new RoleModel())->findAll(), 'id', 'slug');
            $staff = [
                ['Thabo Molapo', 'manager@demolodge.test', 'Branch Manager', 'branch_manager', [$main['id']]],
                ['Palesa Ntho', 'reception@demolodge.test', 'Receptionist', 'receptionist', [$roma]],
                ['Mpho Sello', 'finance@demolodge.test', 'Finance Officer', 'finance_officer', null],
                ['Neo Lebona', 'events@demolodge.test', 'Event Manager', 'event_manager', null],
            ];
            self::seedResources($main['id'], $roma);
            self::seedCustomers();
            self::seedAccommodation($roma);
            self::seedMarketplace();

            foreach ($staff as [$name, $email, $title, $role, $branchIds]) {
                $userId = (new UserModel())->create([
                    'name' => $name, 'email' => $email, 'job_title' => $title, 'status' => 'active',
                    'password_hash' => AuthService::hashPassword(self::PASSWORD),
                    'all_branches'  => $branchIds === null ? 1 : 0,
                ]);
                (new UserRoleModel())->insert(['user_id' => $userId, 'role_id' => $roles[$role]]);
                foreach ($branchIds ?? [] as $branchId) {
                    (new UserBranchModel())->insert(['user_id' => $userId, 'branch_id' => $branchId]);
                }
            }
            self::seedHousekeeping($roma);
        });
    }

    /**
     * Keep a previously seeded development tenant useful as implemented
     * modules are added. Missing switches are enabled, while an existing
     * disabled switch is respected as an explicit user choice.
     */
    private function upgradeExistingDemo(array $tenant): void
    {
        $rows = array_column((new TenantModuleModel())->forTenant($tenant['id'])->findAll(), null, 'module_key');
        foreach (['customers', 'resources', 'bookings', 'accommodation', 'housekeeping', 'marketplace'] as $moduleKey) {
            if (! isset($rows[$moduleKey])) {
                service('moduleService')->enable($tenant['id'], $moduleKey, true);
                $rows[$moduleKey] = ['enabled' => 1];
            }
        }

        service('tenantContext')->runAs($tenant, static function (): void {
            if ((new CustomerModel())->countAllResults() === 0) {
                self::seedCustomers();
            }
            $roma = (new BranchModel())->where('code', 'ROM')->first();
            if ($roma !== null) self::seedAccommodation($roma['id']);
            if ($roma !== null) self::seedHousekeeping($roma['id']);
            self::seedMarketplace();
        });
    }

    private static function seedHousekeeping(string $branchId): void
    {
        $role=(new RoleModel())->where('slug','housekeeper')->first();
        if(!$role){$roleId=(new RoleModel())->create(['name'=>'Housekeeper','slug'=>'housekeeper','description'=>'Assigned room cleaning work','is_system'=>1]);foreach(['dashboard.view','housekeeping.view','housekeeping.tasks.view','housekeeping.tasks.start','housekeeping.tasks.complete'] as $permission)(new RolePermissionModel())->insert(['role_id'=>$roleId,'permission_key'=>$permission]);$role=(new RoleModel())->find($roleId);}
        $supervisorRole=(new RoleModel())->where('slug','housekeeping_supervisor')->first();
        if(!$supervisorRole){$roleId=(new RoleModel())->create(['name'=>'Housekeeping Supervisor','slug'=>'housekeeping_supervisor','description'=>'Assigns and inspects room cleaning work','is_system'=>1]);foreach(['dashboard.view','housekeeping.*'] as $permission)(new RolePermissionModel())->insert(['role_id'=>$roleId,'permission_key'=>$permission]);$supervisorRole=(new RoleModel())->find($roleId);}
        $users=[];foreach([['Alice Mofokeng','alice@demolodge.test'],['Lineo Ramatla','lineo@demolodge.test']] as [$name,$email]){$user=(new UserModel())->where('email',$email)->first();if(!$user){$id=(new UserModel())->create(['name'=>$name,'email'=>$email,'job_title'=>'Housekeeper','status'=>'active','password_hash'=>AuthService::hashPassword(self::PASSWORD),'all_branches'=>0]);(new UserRoleModel())->insert(['user_id'=>$id,'role_id'=>$role['id']]);(new UserBranchModel())->insert(['user_id'=>$id,'branch_id'=>$branchId]);$user=(new UserModel())->find($id);}$users[]=$user;}
        $supervisor=(new UserModel())->where('email','supervisor@demolodge.test')->first();if(!$supervisor){$id=(new UserModel())->create(['name'=>'Mamello Posholi','email'=>'supervisor@demolodge.test','job_title'=>'Housekeeping Supervisor','status'=>'active','password_hash'=>AuthService::hashPassword(self::PASSWORD),'all_branches'=>0]);(new UserRoleModel())->insert(['user_id'=>$id,'role_id'=>$supervisorRole['id']]);(new UserBranchModel())->insert(['user_id'=>$id,'branch_id'=>$branchId]);}
        $rooms=(new RoomModel())->where('branch_id',$branchId)->orderBy('room_number')->findAll();if(!$rooms)return;$status=new RoomStatusService(service('tenantContext'),service('audit'));$status->bootstrap();$states=['inspected','dirty','cleaning','out_of_service'];foreach($states as $i=>$state)if(isset($rooms[$i]))$status->transition($rooms[$i]['id'],$state,'Development demo state',null,true);
        if((new TaskModel())->countAllResults()===0){$tasks=new TaskService(service('tenantContext'),service('audit'),$status,new ChecklistService(service('tenantContext'),service('audit')));if(isset($rooms[1]))$tasks->create(['room_id'=>$rooms[1]['id'],'task_type'=>'checkout_clean','priority'=>'high']);if(isset($rooms[2])){$task=$tasks->create(['room_id'=>$rooms[2]['id'],'task_type'=>'checkout_clean','priority'=>'urgent','assigned_to'=>$users[0]['id']]);(new TaskModel())->update($task['id'],['status'=>'in_progress','started_at'=>date('Y-m-d H:i:s')]);}}
        if(isset($rooms[3])&&(new IssueModel())->countAllResults()===0)(new IssueModel())->create(['branch_id'=>$branchId,'room_id'=>$rooms[3]['id'],'reported_by'=>$users[1]['id'],'category'=>'maintenance','description'=>'Bathroom tap leaking','severity'=>'high','status'=>'open']);
    }

    private static function seedAccommodation(string $branchId): void
    {
        // Room types are the public sellable inventory; legacy demo unit cards
        // remain internal resources so marketplace search does not show duplicates.
        (new ResourceModel())->whereIn('code', ['R101', 'R102', 'R201'])->set(['publicly_bookable' => 0])->update();
        if ((new RoomTypeModel())->countAllResults() > 0) return;
        $catalog = new AccommodationCatalogService(service('tenantContext'), service('audit'));
        $definitions = [
            ['Standard Room','STD',850,2,1,[['type'=>'queen','quantity'=>1]],['101','102','103','104']],
            ['Deluxe Room','DLX',1300,2,1,[['type'=>'king','quantity'=>1]],['201','202']],
            ['Family Chalet','CHALET',1800,4,2,[['type'=>'queen','quantity'=>1],['type'=>'single','quantity'=>2]],['Chalet 1','Chalet 2']],
        ];
        $types=[];
        foreach($definitions as [$name,$code,$rate,$adults,$children,$beds,$units]){
            $type=$catalog->createRoomType(['branch_id'=>$branchId,'name'=>$name,'code'=>$code,'description'=>"Comfortable {$name} at Roma Lodge.",'maximum_adults'=>$adults,'maximum_children'=>$children,'maximum_occupancy'=>$adults+$children,'base_rate'=>$rate,'currency'=>'LSL','bed_configuration'=>$beds,'minimum_stay_nights'=>1,'publicly_bookable'=>true]);$types[$code]=$type;
            foreach($units as $unit)$catalog->createRoom(['branch_id'=>$branchId,'room_type_id'=>$type['id'],'room_number'=>$unit,'floor'=>str_starts_with($unit,'2')?'2':'1','status'=>'available']);
        }
        $roomOnly=$catalog->createRatePlan(['name'=>'Room Only','code'=>'ROOMONLY','meal_plan'=>'room_only','refundable'=>1,'active'=>1]);
        $breakfast=$catalog->createRatePlan(['name'=>'Bed & Breakfast','code'=>'BB','meal_plan'=>'breakfast','description'=>'Breakfast included for registered guests.','refundable'=>1,'active'=>1]);
        foreach($types as $type){$catalog->createRate(['room_type_id'=>$type['id'],'rate_plan_id'=>$roomOnly['id'],'name'=>'Standard nightly rate','amount'=>$type['base_rate'],'rate_kind'=>'base','active'=>1,'priority'=>0]);$catalog->createRate(['room_type_id'=>$type['id'],'rate_plan_id'=>$breakfast['id'],'name'=>'Breakfast rate','amount'=>$type['base_rate']+180,'rate_kind'=>'base','active'=>1,'priority'=>0]);}
        $catalog->createExtra(['name'=>'Airport Transfer','description'=>'One-way airport transfer','pricing_type'=>'per_stay','price'=>650,'active'=>1]);
        $catalog->createExtra(['name'=>'Baby Cot','description'=>'Cot prepared in room','pricing_type'=>'per_stay','price'=>120,'active'=>1]);

        $customer=(new CustomerModel())->where('email','palesa.mokoena@example.test')->first();
        if($customer && (new StayModel())->countAllResults()===0){$in=date('Y-m-d',strtotime('+10 days'));$out=date('Y-m-d',strtotime('+13 days'));$availability=new AvailabilityService(service('tenantContext'),service('moduleService'));$stays=new StayService(service('tenantContext'),new BookingService(service('tenantContext'),$availability,new PricingService(service('tenantContext')),service('audit')),new AccommodationPricingService(),service('audit'));$stays->create(['branch_id'=>$branchId,'customer_id'=>$customer['id'],'check_in'=>$in,'check_out'=>$out,'adults'=>2,'children'=>0,'rooms'=>[['room_type_id'=>$types['DLX']['id'],'rate_plan_id'=>$breakfast['id'],'quantity'=>1,'adults'=>2,'children'=>0]],'special_requests'=>'Demo anniversary stay']);}
    }

    private static function seedMarketplace(): void
    {
        if ((new MarketplaceProfileModel())->first() === null) {
            (new MarketplaceProfileModel())->insert([
                'marketplace_enabled' => 1, 'public_profile_enabled' => 1,
                'headline' => 'Conferences, celebrations and mountain stays in Lesotho',
                'description' => 'A welcoming lodge and events destination with spaces for meetings, celebrations and overnight stays.',
                'business_types' => ['Accommodation', 'Conference', 'Events'],
                'is_featured' => 1, 'is_promoted' => 0, 'promotion_priority' => 100,
            ]);
        }
        if ((new AdvertModel())->where('title', 'Plan your next gathering in the mountains')->first() === null) {
            (new AdvertModel())->insert([
                'tenant_id' => service('tenantContext')->requireTenantId(),
                'title' => 'Plan your next gathering in the mountains',
                'description' => 'Discover stays and versatile event spaces at Indawo Demo Lodge.',
                'image_path' => 'assets/marketplace/indawo-hero.jpg', 'target_url' => '/' . self::SLUG,
                'placement' => 'HOME_MID_BANNER', 'advert_type' => 'banner', 'advertiser_name' => 'Indawo Demo Lodge',
                'priority' => 100, 'status' => 'active', 'targeting' => [],
            ]);
        }
    }

    private static function seedCustomers(): void
    {
        $service = new CustomerService(service('tenantContext'), service('audit'));
        $service->create([
            'type' => 'institution', 'name' => 'Mpho Ndlovu', 'organisation_name' => 'ABC Leadership Institute',
            'email' => 'events@abcleadership.test', 'phone' => '+266 5888 0100',
            'registration_number' => 'ABC-LI-2026', 'address' => ['line1' => 'Kingsway', 'city' => 'Maseru', 'country' => 'LS'],
            'notes' => 'Annual leadership conference organiser.',
        ]);
        $service->create([
            'type' => 'company', 'name' => 'Lerato Thamae', 'organisation_name' => 'Maluti Consulting',
            'email' => 'admin@maluticonsulting.test', 'phone' => '+266 5777 0200', 'address' => ['city' => 'Maseru', 'country' => 'LS'],
        ]);
        $service->create([
            'type' => 'individual', 'name' => 'Palesa Mokoena', 'email' => 'palesa.mokoena@example.test',
            'phone' => '+266 5666 0300', 'source' => 'walk_in', 'address' => ['city' => 'Roma', 'country' => 'LS'],
        ]);
    }

    /**
     * Phase 2 demo resources (spec §50). Rooms are modelled as nightly
     * resources until the Accommodation module ships.
     */
    private static function seedResources(string $maseruId, string $romaId): void
    {
        $types     = array_column((new ResourceTypeModel())->findAll(), 'id', 'slug');
        $amenities = array_column((new AmenityModel())->findAll(), 'id', 'name');
        $weekday   = ['open' => '07:00', 'close' => '23:00'];
        $hours     = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], $weekday);

        $resources = [
            ['GCH', 'Grand Conference Hall', 'conference-hall', $maseruId, 'hourly', 300, 1, 850, 2000, ['min' => 120, 'max' => 960, 'bb' => 60, 'ba' => 60, 'hours' => $hours, 'public' => 1, 'approval' => 1],
                ['layout' => 'Theatre', 'has_stage' => true], ['Wi-Fi', 'Projector', 'Sound system', 'Air conditioning', 'Parking', 'Wheelchair access']],
            ['BRA', 'Boardroom A', 'meeting-room', $maseruId, 'hourly', 16, 1, 250, 0, ['min' => 60, 'max' => 600, 'bb' => 15, 'ba' => 15, 'hours' => $hours, 'public' => 1, 'approval' => 0],
                ['has_screen' => true], ['Wi-Fi', 'Air conditioning', 'Natural light']],
            ['KIT', 'Kitchen', 'kitchen', $maseruId, 'daily', null, 1, 1500, 500, ['public' => 0], [], []],
            ['PAS', 'PA System', 'equipment', $maseruId, 'quantity', null, 2, 400, 0, ['public' => 0], [], []],
            ['PRJ', 'Projector', 'equipment', $maseruId, 'quantity', null, 4, 200, 0, ['public' => 0], [], []],
            ['R101', 'Standard Room 101', 'guest-room', $romaId, 'nightly', 2, 1, 950, 0, ['in' => '14:00', 'out' => '10:00', 'public' => 1, 'max' => 30],
                ['bed_configuration' => '1 Queen', 'floor' => 1], ['Wi-Fi', 'Parking']],
            ['R102', 'Standard Room 102', 'guest-room', $romaId, 'nightly', 2, 1, 950, 0, ['in' => '14:00', 'out' => '10:00', 'public' => 1, 'max' => 30],
                ['bed_configuration' => '2 Singles', 'floor' => 1], ['Wi-Fi', 'Parking']],
            ['R201', 'Deluxe Room 201', 'guest-room', $romaId, 'nightly', 3, 1, 1450, 0, ['in' => '14:00', 'out' => '10:00', 'public' => 1, 'max' => 30],
                ['bed_configuration' => '1 King + sofa bed', 'floor' => 2], ['Wi-Fi', 'Parking', 'Air conditioning']],
        ];

        $ids = [];
        foreach ($resources as $i => [$code, $name, $type, $branch, $mode, $capacity, $qty, $price, $deposit, $o, $attrs, $am]) {
            $ids[$code] = (new ResourceModel())->create([
                'branch_id' => $branch, 'resource_type_id' => $types[$type], 'name' => $name, 'code' => $code,
                'booking_mode' => $mode, 'capacity' => $capacity, 'quantity' => $qty, 'price' => $price, 'currency' => 'LSL',
                'deposit' => $deposit, 'status' => 'active', 'minimum_duration' => $o['min'] ?? null, 'maximum_duration' => $o['max'] ?? null,
                'buffer_before' => $o['bb'] ?? 0, 'buffer_after' => $o['ba'] ?? 0, 'check_in_time' => $o['in'] ?? null,
                'check_out_time' => $o['out'] ?? null, 'operating_hours' => $o['hours'] ?? null, 'publicly_bookable' => $o['public'] ?? 0,
                'requires_approval' => $o['approval'] ?? 0, 'attributes' => $attrs, 'images' => [], 'sort_order' => $i,
            ]);
            foreach ($am as $amenity) {
                (new ResourceAmenityModel())->insert(['resource_id' => $ids[$code], 'amenity_id' => $amenities[$amenity]]);
            }
        }

        (new PriceRuleModel())->create(['resource_id' => $ids['GCH'], 'name' => 'Weekend', 'rule_type' => 'percentage', 'value' => 20, 'days_of_week' => [6, 7], 'priority' => 10, 'is_active' => 1]);
        (new PriceRuleModel())->create(['resource_id' => $ids['R201'], 'name' => 'Festive season', 'rule_type' => 'override', 'value' => 1650,
            'starts_on' => date('Y') . '-12-15', 'ends_on' => (date('Y') + 1) . '-01-05', 'priority' => 20, 'is_active' => 1]);

        $tuesday = date('Y-m-d', strtotime('next tuesday'));
        (new ClosureModel())->create(['resource_id' => $ids['BRA'], 'branch_id' => $maseruId, 'type' => 'maintenance', 'title' => 'Aircon service',
            'starts_at' => "{$tuesday} 08:00:00", 'ends_at' => "{$tuesday} 12:00:00"]);
        $friday = date('Y-m-d', strtotime('next friday'));
        (new ClosureModel())->create(['resource_id' => null, 'branch_id' => $romaId, 'type' => 'blackout', 'title' => 'Staff training day',
            'starts_at' => "{$friday} 00:00:00", 'ends_at' => date('Y-m-d', strtotime($friday . ' +1 day')) . ' 00:00:00']);
    }
}
