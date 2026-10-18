<?php

namespace App\Database\Seeds;

use App\Models\SubscriptionPlanModel;
use App\Models\TenantModel;
use App\Modules\Accommodation\Models\{ExtraModel, RateModel, RatePlanModel, RoomModel, RoomTypeModel};
use App\Modules\Accommodation\Services\AccommodationCatalogService;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Marketplace\Models\MarketplaceProfileModel;
use App\Modules\Resources\Models\{AmenityModel, PriceRuleModel, ResourceAmenityModel, ResourceModel, ResourceTypeModel};
use App\Platform\Services\TenantProvisioningService;
use CodeIgniter\Database\Seeder;

/** Additional idempotent development tenants for marketplace, resource and accommodation testing. */
class DemoOrganisationsSeeder extends Seeder
{
    public const PASSWORD = 'DemoBusiness!2026';

    public function run(): void
    {
        foreach ($this->organisations() as $definition) {
            $this->seedOrganisation($definition);
        }
    }

    private function seedOrganisation(array $definition): void
    {
        $tenant = (new TenantModel())->findBySlug($definition['slug']);
        if ($tenant === null) {
            $plan = (new SubscriptionPlanModel())->where('code', 'enterprise')->first();
            $provisioning = new TenantProvisioningService(service('subscriptionService'), service('moduleService'), service('tenantContext'), service('audit'));
            $result = $provisioning->provision([
                'name' => $definition['name'], 'slug' => $definition['slug'], 'email' => $definition['email'],
                'phone' => $definition['phone'], 'country' => 'LS', 'currency' => 'LSL', 'timezone' => 'Africa/Maseru',
                'plan_id' => $plan['id'], 'trial_days' => 0, 'branch_name' => $definition['branch']['name'],
                'admin' => ['name' => $definition['admin_name'], 'email' => $definition['admin_email'], 'password' => self::PASSWORD],
            ]);
            $tenant = $result['tenant'];
        }

        (new TenantModel())->update($tenant['id'], [
            'legal_name' => $definition['name'] . ' (Pty) Ltd', 'phone' => $definition['phone'],
            'address' => ['line1' => $definition['branch']['address'], 'city' => $definition['branch']['city'], 'country' => 'LS'],
            'branding' => [
                'primary_color' => $definition['primary'], 'secondary_color' => $definition['secondary'],
                'tagline' => $definition['tagline'], 'about' => $definition['description'],
                'banner_url' => '/assets/marketplace/indawo-hero.jpg',
            ],
        ]);
        $tenant = (new TenantModel())->find($tenant['id']);

        service('tenantContext')->runAs($tenant, function () use ($definition): void {
            $branch = (new BranchModel())->where('is_main', 1)->first();
            (new BranchModel())->update($branch['id'], [
                'name' => $definition['branch']['name'], 'code' => $definition['branch']['code'],
                'address_line1' => $definition['branch']['address'], 'city' => $definition['branch']['city'],
                'region' => $definition['branch']['region'], 'phone' => $definition['phone'],
                'latitude' => $definition['branch']['lat'], 'longitude' => $definition['branch']['lng'],
            ]);
            $branch = (new BranchModel())->find($branch['id']);

            $this->seedResources($branch['id'], $definition['resources']);
            if ($definition['rooms'] !== []) $this->seedAccommodation($branch['id'], $definition['rooms']);
            $this->seedMarketplace($definition);
        });
    }

    private function seedResources(string $branchId, array $definitions): void
    {
        foreach ([
            'outdoor-space' => ['Outdoor Event Space', 'outdoor', 'daily', 'bi-tree'],
            'event-space' => ['Event Space', 'venue', 'daily', 'bi-stars'],
            'coworking-space' => ['Coworking Space', 'room', 'quantity', 'bi-laptop'],
            'studio' => ['Studio', 'room', 'hourly', 'bi-mic'],
        ] as $slug => [$name, $category, $mode, $icon]) {
            if ((new ResourceTypeModel())->where('slug', $slug)->first() === null) {
                (new ResourceTypeModel())->create(['name' => $name, 'slug' => $slug, 'category' => $category, 'default_booking_mode' => $mode, 'icon' => $icon, 'custom_fields' => [], 'is_active' => 1, 'sort_order' => 50]);
            }
        }
        $types = array_column((new ResourceTypeModel())->findAll(), 'id', 'slug');
        $amenities = array_column((new AmenityModel())->findAll(), 'id', 'name');
        $hours = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], ['open' => '07:00', 'close' => '22:00']);

        foreach ($definitions as $index => $definition) {
            if ((new ResourceModel())->withDeleted()->where('code', $definition['code'])->first() !== null) continue;
            $id = (new ResourceModel())->create([
                'branch_id' => $branchId, 'resource_type_id' => $types[$definition['type']],
                'name' => $definition['name'], 'code' => $definition['code'], 'description' => $definition['description'],
                'capacity' => $definition['capacity'], 'quantity' => $definition['quantity'] ?? 1,
                'booking_mode' => $definition['mode'], 'status' => 'active', 'price' => $definition['price'], 'currency' => 'LSL',
                'deposit' => $definition['deposit'] ?? 0, 'minimum_duration' => $definition['mode'] === 'hourly' ? 60 : 1,
                'maximum_duration' => $definition['mode'] === 'hourly' ? 720 : null,
                'buffer_before' => $definition['mode'] === 'hourly' ? 15 : 0, 'buffer_after' => $definition['mode'] === 'hourly' ? 15 : 0,
                'operating_hours' => $definition['mode'] === 'hourly' ? $hours : null,
                'publicly_bookable' => $definition['public'] ?? 1, 'requires_approval' => $definition['approval'] ?? 1,
                'images' => ['assets/marketplace/indawo-hero.jpg'], 'attributes' => $definition['attributes'] ?? [], 'sort_order' => $index,
            ]);
            foreach ($definition['amenities'] ?? [] as $name) {
                if (isset($amenities[$name])) (new ResourceAmenityModel())->insert(['resource_id' => $id, 'amenity_id' => $amenities[$name]]);
            }
            if (! empty($definition['weekend_markup'])) {
                (new PriceRuleModel())->create(['resource_id' => $id, 'name' => 'Weekend demand', 'rule_type' => 'percentage', 'value' => $definition['weekend_markup'], 'days_of_week' => [6, 7], 'priority' => 10, 'is_active' => 1]);
            }
        }
    }

    private function seedAccommodation(string $branchId, array $definitions): void
    {
        $catalog = new AccommodationCatalogService(service('tenantContext'), service('audit'));
        $plans = [];
        foreach ([['ROOMONLY', 'Room Only', 'room_only', 0], ['BB', 'Bed & Breakfast', 'breakfast', 160]] as [$code, $name, $meal, $uplift]) {
            $plans[$code] = (new RatePlanModel())->where('code', $code)->first()
                ?? $catalog->createRatePlan(['name' => $name, 'code' => $code, 'meal_plan' => $meal, 'refundable' => 1, 'active' => 1]);
            $plans[$code]['uplift'] = $uplift;
        }

        foreach ($definitions as $definition) {
            $type = (new RoomTypeModel())->where('code', $definition['code'])->first();
            if ($type === null) {
                $type = $catalog->createRoomType([
                    'branch_id' => $branchId, 'name' => $definition['name'], 'code' => $definition['code'],
                    'description' => $definition['description'], 'maximum_adults' => $definition['adults'],
                    'maximum_children' => $definition['children'], 'maximum_occupancy' => $definition['adults'] + $definition['children'],
                    'base_rate' => $definition['price'], 'currency' => 'LSL', 'bed_configuration' => $definition['beds'],
                    'minimum_stay_nights' => 1, 'publicly_bookable' => true,
                ]);
            }
            foreach ($definition['units'] as $unit) {
                if ((new RoomModel())->where('branch_id', $branchId)->where('room_number', $unit)->first() === null) {
                    $catalog->createRoom(['branch_id' => $branchId, 'room_type_id' => $type['id'], 'room_number' => $unit, 'status' => 'available']);
                }
            }
            foreach ($plans as $plan) {
                if ((new RateModel())->where('room_type_id', $type['id'])->where('rate_plan_id', $plan['id'])->where('name', 'Demo base rate')->first() === null) {
                    $catalog->createRate(['room_type_id' => $type['id'], 'rate_plan_id' => $plan['id'], 'name' => 'Demo base rate', 'amount' => $definition['price'] + $plan['uplift'], 'rate_kind' => 'base', 'priority' => 0, 'active' => 1]);
                }
            }
        }
        foreach ([['Airport Transfer', 'per_stay', 700], ['Dinner', 'per_person_per_night', 220], ['Late Checkout', 'per_stay', 350]] as [$name, $pricing, $price]) {
            if ((new ExtraModel())->where('name', $name)->first() === null) $catalog->createExtra(['name' => $name, 'pricing_type' => $pricing, 'price' => $price, 'active' => 1]);
        }
    }

    private function seedMarketplace(array $definition): void
    {
        $profile = (new MarketplaceProfileModel())->first();
        $data = [
            'marketplace_enabled' => 1, 'public_profile_enabled' => 1, 'headline' => $definition['tagline'],
            'description' => $definition['description'], 'cover_image_path' => 'assets/marketplace/indawo-hero.jpg',
            'business_types' => $definition['business_types'], 'is_featured' => $definition['featured'] ? 1 : 0,
            'is_promoted' => 0, 'promotion_priority' => $definition['featured'] ? 80 : 20,
        ];
        if ($profile === null) (new MarketplaceProfileModel())->insert($data); else (new MarketplaceProfileModel())->update($profile['id'], $data);
    }

    private function organisations(): array
    {
        return [
            [
                'name' => 'Maluti Mountain Retreat', 'slug' => 'maluti-mountain-retreat', 'email' => 'hello@malutiretreat.test',
                'phone' => '+266 2291 1100', 'admin_name' => 'Masechaba Thokoa', 'admin_email' => 'admin@malutiretreat.test',
                'primary' => '#24453b', 'secondary' => '#d6a85f', 'tagline' => 'Highland comfort beneath the Maluti peaks',
                'description' => 'A mountain retreat in Mokhotlong with warm rooms, intimate meetings and riverside celebrations.',
                'business_types' => ['Accommodation', 'Conference', 'Weddings'], 'featured' => true,
                'branch' => ['name' => 'Mokhotlong Retreat', 'code' => 'MOK', 'city' => 'Mokhotlong', 'region' => 'Mokhotlong', 'address' => 'Main North 1 Road', 'lat' => -29.2894, 'lng' => 29.0653],
                'resources' => [
                    ['code'=>'MMR-HALL','name'=>'Basotho Hall','type'=>'conference-hall','description'=>'Timber-lined hall for conferences and celebrations.','capacity'=>180,'mode'=>'hourly','price'=>720,'deposit'=>1800,'amenities'=>['Wi-Fi','Projector','Sound system','Parking'],'weekend_markup'=>15],
                    ['code'=>'MMR-BOARD','name'=>'Mountain Boardroom','type'=>'meeting-room','description'=>'Private executive boardroom with mountain views.','capacity'=>18,'mode'=>'hourly','price'=>280,'amenities'=>['Wi-Fi','Projector','Natural light']],
                    ['code'=>'MMR-PAV','name'=>'Riverside Pavilion','type'=>'outdoor-space','description'=>'Covered riverside venue for ceremonies and lunches.','capacity'=>120,'mode'=>'daily','price'=>4500,'deposit'=>1200,'amenities'=>['Parking','Natural light'],'weekend_markup'=>20],
                ],
                'rooms' => [
                    ['name'=>'Mountain Suite','code'=>'MMS','description'=>'Spacious king suite with a highland outlook.','adults'=>2,'children'=>2,'price'=>1450,'beds'=>[['type'=>'king','quantity'=>1],['type'=>'sofa_bed','quantity'=>1]],'units'=>['Suite 1','Suite 2','Suite 3','Suite 4']],
                    ['name'=>'Stone Rondavel','code'=>'ROND','description'=>'Traditional-inspired round room with modern comforts.','adults'=>2,'children'=>0,'price'=>980,'beds'=>[['type'=>'queen','quantity'=>1]],'units'=>['Rondavel 1','Rondavel 2','Rondavel 3','Rondavel 4','Rondavel 5','Rondavel 6']],
                ],
            ],
            [
                'name' => 'Semonkong Falls Lodge', 'slug' => 'semonkong-falls-lodge', 'email' => 'stay@semonkongfalls.test',
                'phone' => '+266 2700 2200', 'admin_name' => 'Nthabeleng Ralebitso', 'admin_email' => 'admin@semonkongfalls.test',
                'primary' => '#173f5f', 'secondary' => '#f2a65a', 'tagline' => 'Stay close to the smoke that thunders',
                'description' => 'A relaxed adventure lodge serving travellers, families and small groups near Maletsunyane Falls.',
                'business_types' => ['Accommodation', 'Adventure', 'Groups'], 'featured' => true,
                'branch' => ['name' => 'Semonkong Lodge', 'code' => 'SMK', 'city' => 'Semonkong', 'region' => 'Maseru', 'address' => 'Maletsunyane Road', 'lat' => -29.8467, 'lng' => 28.0544],
                'resources' => [
                    ['code'=>'SFL-FIRE','name'=>'Fireside Function Room','type'=>'conference-hall','description'=>'Rustic indoor venue for group dinners and workshops.','capacity'=>90,'mode'=>'hourly','price'=>520,'deposit'=>1000,'amenities'=>['Wi-Fi','Sound system','Parking']],
                    ['code'=>'SFL-LAPA','name'=>'Falls View Lapa','type'=>'outdoor-space','description'=>'Open-air gathering space for private functions.','capacity'=>140,'mode'=>'daily','price'=>3800,'deposit'=>900,'amenities'=>['Parking','Natural light'],'weekend_markup'=>20],
                ],
                'rooms' => [
                    ['name'=>'Waterfall View Chalet','code'=>'WVC','description'=>'Private family chalet overlooking the valley.','adults'=>3,'children'=>2,'price'=>1950,'beds'=>[['type'=>'queen','quantity'=>1],['type'=>'single','quantity'=>2]],'units'=>['Chalet 1','Chalet 2','Chalet 3','Chalet 4']],
                    ['name'=>'Garden Rondavel','code'=>'GDR','description'=>'Cosy ensuite rondavel set in the lodge gardens.','adults'=>2,'children'=>1,'price'=>900,'beds'=>[['type'=>'double','quantity'=>1]],'units'=>['Garden 1','Garden 2','Garden 3','Garden 4','Garden 5','Garden 6','Garden 7','Garden 8']],
                    ['name'=>'Backpacker Twin','code'=>'BPT','description'=>'Simple twin room for hikers and tour groups.','adults'=>2,'children'=>0,'price'=>600,'beds'=>[['type'=>'single','quantity'=>2]],'units'=>['Twin 1','Twin 2','Twin 3','Twin 4','Twin 5','Twin 6']],
                ],
            ],
            [
                'name' => 'Thaba Bosiu Cultural Centre', 'slug' => 'thaba-bosiu-cultural-centre', 'email' => 'events@thababosiu.test',
                'phone' => '+266 2835 3300', 'admin_name' => 'Teboho Moshoeshoe', 'admin_email' => 'admin@thababosiu.test',
                'primary' => '#6b3d2e', 'secondary' => '#d8b26e', 'tagline' => 'Gather where Lesotho’s story began',
                'description' => 'Cultural and event spaces for performances, exhibitions, workshops and landmark celebrations.',
                'business_types' => ['Culture', 'Events', 'Conference'], 'featured' => true,
                'branch' => ['name' => 'Thaba Bosiu Centre', 'code' => 'TBC', 'city' => 'Thaba Bosiu', 'region' => 'Maseru', 'address' => 'Thaba Bosiu Cultural Village', 'lat' => -29.3500, 'lng' => 27.6833],
                'resources' => [
                    ['code'=>'TBC-AMPH','name'=>'Heritage Amphitheatre','type'=>'outdoor-space','description'=>'Large open-air performance and ceremony venue.','capacity'=>500,'mode'=>'daily','price'=>7500,'deposit'=>2500,'amenities'=>['Sound system','Parking','Wheelchair access'],'weekend_markup'=>25],
                    ['code'=>'TBC-HALL','name'=>'Moshoeshoe Heritage Hall','type'=>'conference-hall','description'=>'Flexible hall for conferences, banquets and cultural programmes.','capacity'=>220,'mode'=>'hourly','price'=>1100,'deposit'=>2200,'amenities'=>['Wi-Fi','Projector','Sound system','Parking','Wheelchair access']],
                    ['code'=>'TBC-STUDIO','name'=>'Craft Workshop Studio','type'=>'meeting-room','description'=>'Bright practical room for workshops and training.','capacity'=>40,'mode'=>'hourly','price'=>350,'amenities'=>['Wi-Fi','Natural light']],
                    ['code'=>'TBC-GALLERY','name'=>'Exhibition Gallery','type'=>'event-space','description'=>'Gallery for exhibitions, launches and receptions.','capacity'=>120,'mode'=>'daily','price'=>2800,'deposit'=>700,'amenities'=>['Parking','Wheelchair access']],
                ],
                'rooms' => [],
            ],
            [
                'name' => 'Leribe Business Hub', 'slug' => 'leribe-business-hub', 'email' => 'bookings@leribehub.test',
                'phone' => '+266 2240 4400', 'admin_name' => 'Lineo Mahase', 'admin_email' => 'admin@leribehub.test',
                'primary' => '#253858', 'secondary' => '#36b37e', 'tagline' => 'Meet, work and create in Hlotse',
                'description' => 'Flexible work, training and production spaces for northern Lesotho’s teams and entrepreneurs.',
                'business_types' => ['Coworking', 'Meetings', 'Training'], 'featured' => false,
                'branch' => ['name' => 'Hlotse Hub', 'code' => 'HLT', 'city' => 'Hlotse', 'region' => 'Leribe', 'address' => 'Market Road', 'lat' => -28.8718, 'lng' => 28.0450],
                'resources' => [
                    ['code'=>'LBH-TRAIN','name'=>'Training Room','type'=>'conference-hall','description'=>'Configurable classroom for training and presentations.','capacity'=>60,'mode'=>'hourly','price'=>420,'deposit'=>500,'amenities'=>['Wi-Fi','Projector','Air conditioning']],
                    ['code'=>'LBH-BOARD','name'=>'Executive Boardroom','type'=>'meeting-room','description'=>'Connected boardroom for leadership meetings.','capacity'=>14,'mode'=>'hourly','price'=>240,'amenities'=>['Wi-Fi','Projector','Air conditioning']],
                    ['code'=>'LBH-DESK','name'=>'Hot Desk Pass','type'=>'coworking-space','description'=>'Day access to a desk, Wi-Fi and shared facilities.','capacity'=>1,'quantity'=>24,'mode'=>'quantity','price'=>90,'approval'=>0,'amenities'=>['Wi-Fi','Parking']],
                    ['code'=>'LBH-POD','name'=>'Podcast Studio','type'=>'studio','description'=>'Acoustically treated recording room for four people.','capacity'=>4,'mode'=>'hourly','price'=>300,'amenities'=>['Wi-Fi','Air conditioning']],
                    ['code'=>'LBH-ROOF','name'=>'Rooftop Event Space','type'=>'event-space','description'=>'Informal rooftop venue for launches and networking.','capacity'=>100,'mode'=>'hourly','price'=>650,'deposit'=>1000,'amenities'=>['Wi-Fi','Sound system','Natural light'],'weekend_markup'=>15],
                ],
                'rooms' => [],
            ],
        ];
    }
}
