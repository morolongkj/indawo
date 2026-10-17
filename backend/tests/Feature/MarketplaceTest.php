<?php

namespace Tests\Feature;

use App\Modules\Branches\Models\BranchModel;
use App\Modules\Marketplace\Models\AdvertModel;
use App\Modules\Resources\Models\ResourceTypeModel;
use Tests\Support\TestCase;

/** Public discovery must remain explicitly opted-in, module-aware and safe. */
final class MarketplaceTest extends TestCase
{
    private function optIn(array $tenant, array $overrides = []): void
    {
        $this->api('put', 'marketplace/profile', $tenant['token'], [
            'marketplace_enabled' => true,
            'public_profile_enabled' => true,
            'headline' => 'A place worth discovering',
            'description' => 'Public marketplace description.',
            'business_types' => ['Accommodation', 'Conference'],
            ...$overrides,
        ])->assertStatus(200);
    }

    private function createResource(array $tenant, string $typeSlug, string $name, array $overrides = []): array
    {
        [$branch, $type] = service('tenantContext')->runAs($tenant['tenant'], static fn () => [
            (new BranchModel())->where('is_main', 1)->first(),
            (new ResourceTypeModel())->where('slug', $typeSlug)->first(),
        ]);

        return $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $branch['id'], 'resource_type_id' => $type['id'], 'name' => $name,
            'code' => strtoupper(substr(preg_replace('/[^a-z]/i', '', $name), 0, 8)),
            'capacity' => 120, 'price' => 950, 'publicly_bookable' => true,
            ...$overrides,
        ]), 201)['data'];
    }

    public function testHomeOnlyReturnsOptedInTenantsAndPublicActiveResources(): void
    {
        $visible = $this->createTenant('Marketplace Lodge');
        $hidden = $this->createTenant('Private Lodge');
        $this->optIn($visible);
        $this->createResource($visible, 'conference-hall', 'Public Hall');
        $this->createResource($visible, 'guest-room', 'Mountain Room');
        $this->createResource($visible, 'meeting-room', 'Private Boardroom', ['publicly_bookable' => false]);
        $this->createResource($hidden, 'conference-hall', 'Hidden Hall');

        $home = $this->expect($this->api('get', 'public/home'), 200)['data'];
        $this->assertSame(['Marketplace Lodge'], array_column($home['featuredTenants'], 'name'));
        $this->assertSame(['Public Hall'], array_column($home['featuredResources'], 'name'));
        $this->assertSame(['Mountain Room'], array_column($home['popularStays'], 'name'));
        $this->assertArrayNotHasKey('attributes', $home['featuredResources'][0]);
    }

    public function testMarketplaceModuleDisableRemovesTenantFromDiscovery(): void
    {
        $tenant = $this->createTenant('Module Aware Lodge');
        $this->optIn($tenant);
        $this->createResource($tenant, 'conference-hall', 'Main Hall');
        $this->api('post', 'modules/marketplace/disable', $tenant['token'], ['cascade' => true])->assertStatus(200);

        $home = $this->expect($this->api('get', 'public/home'), 200)['data'];
        $this->assertSame([], $home['featuredTenants']);
        $this->assertSame([], $home['featuredResources']);
    }

    public function testSearchFiltersIntentLocationCategoryAndCapacity(): void
    {
        $tenant = $this->createTenant('Search Lodge');
        $this->optIn($tenant);
        $this->createResource($tenant, 'conference-hall', 'Large Conference Hall', ['capacity' => 300]);
        $this->createResource($tenant, 'meeting-room', 'Small Meeting Room', ['capacity' => 12]);
        $this->createResource($tenant, 'guest-room', 'Garden Suite', ['capacity' => 2]);

        $result = $this->expect($this->api('get', 'public/search?intent=venues&category=conference&guests=200'), 200)['data'];
        $this->assertSame(1, $result['total']);
        $this->assertSame('Large Conference Hall', $result['items'][0]['name']);

        $stays = $this->expect($this->api('get', 'public/search?intent=stays'), 200)['data'];
        $this->assertSame(['Garden Suite'], array_column($stays['items'], 'name'));
    }

    public function testOnlyCurrentlyActiveAdvertsAreReturned(): void
    {
        (new AdvertModel())->insert([
            'title' => 'Visible offer', 'description' => 'Book now', 'image_path' => 'assets/marketplace/indawo-hero.jpg',
            'target_url' => '/', 'placement' => 'HOME_MID_BANNER', 'advert_type' => 'banner', 'advertiser_name' => 'Indawo',
            'start_at' => date('Y-m-d H:i:s', strtotime('-1 day')), 'end_at' => date('Y-m-d H:i:s', strtotime('+1 day')), 'priority' => 10, 'status' => 'active', 'targeting' => [],
        ]);
        (new AdvertModel())->insert([
            'title' => 'Future offer', 'description' => '', 'image_path' => 'assets/marketplace/indawo-hero.jpg',
            'target_url' => '/', 'placement' => 'HOME_MID_BANNER', 'advert_type' => 'banner', 'advertiser_name' => 'Indawo',
            'start_at' => date('Y-m-d H:i:s', strtotime('+1 day')), 'end_at' => null, 'priority' => 20, 'status' => 'active', 'targeting' => [],
        ]);

        $adverts = $this->expect($this->api('get', 'public/home'), 200)['data']['adverts'];
        $this->assertSame(['Visible offer'], array_column($adverts['HOME_MID_BANNER'], 'title'));
    }

    public function testTenantCanDisableItsDirectPublicProfileSeparately(): void
    {
        $tenant = $this->createTenant('Hidden Profile Lodge');
        $this->optIn($tenant, ['marketplace_enabled' => false, 'public_profile_enabled' => false]);

        $this->assertApiError($this->api('get', "public/{$tenant['tenant']['slug']}/profile"), 404, 'NOT_FOUND');
        $this->assertApiError($this->api('get', "public/{$tenant['tenant']['slug']}/resources"), 404, 'NOT_FOUND');
    }

    public function testAdvertAdministrationIsRestrictedToPlatformAdmins(): void
    {
        $tenant = $this->createTenant('Advert Access Lodge');
        $this->assertApiError($this->api('get', 'platform/adverts'), 401);
        $this->assertApiError($this->api('get', 'platform/adverts', $tenant['token']), 401);
        $data = $this->expect($this->api('get', 'platform/adverts', $this->platformToken()), 200)['data'];
        $this->assertSame([], $data);
    }
}
