<?php

namespace Tests\Feature;

use App\Modules\Branches\Models\BranchModel;
use App\Modules\Resources\Models\ResourceTypeModel;
use Tests\Support\TestCase;

/**
 * Resource engine CRUD: module install hook, types & custom fields,
 * branch scoping, tenant isolation, validation and the module gate.
 *
 * @internal
 */
final class ResourcesTest extends TestCase
{
    private array $t;
    private string $mainBranch;
    private string $secondBranch;
    private array $types;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t            = $this->createTenant('Resource Lodge');
        $this->mainBranch   = service('tenantContext')->runAs($this->t['tenant'], static fn () => (new BranchModel())->where('is_main', 1)->first()['id']);
        $this->secondBranch = $this->expect($this->api('post', 'branches', $this->t['token'], ['name' => 'Roma', 'code' => 'ROM']), 201)['data']['id'];
        $this->types        = array_column($this->expect($this->api('get', 'resource-types', $this->t['token']), 200)['data'], null, 'slug');
    }

    private function hall(array $overrides = [], ?string $token = null): \CodeIgniter\Test\TestResponse
    {
        return $this->api('post', 'resources', $token ?? $this->t['token'], [
            'branch_id'        => $this->mainBranch,
            'resource_type_id' => $this->types['conference-hall']['id'],
            'name'             => 'Grand Hall',
            'code'             => 'gch',
            'capacity'         => 300,
            'price'            => 850,
            'attributes'       => ['layout' => 'Theatre', 'has_stage' => 'true'],
            ...$overrides,
        ]);
    }

    public function testDefaultTypesAndAmenitiesAreSeededOnInstall(): void
    {
        $this->assertArrayHasKey('conference-hall', $this->types);
        $this->assertArrayHasKey('guest-room', $this->types);
        $this->assertSame('nightly', $this->types['guest-room']['default_booking_mode']);
        $this->assertNotEmpty($this->expect($this->api('get', 'amenities', $this->t['token']), 200)['data']);
    }

    public function testCreateResourceAppliesTypeDefaultsAndCustomFields(): void
    {
        $data = $this->expect($this->hall(), 201)['data'];

        $this->assertSame('GCH', $data['code']);
        $this->assertSame('hourly', $data['booking_mode']);
        $this->assertSame('active', $data['status']);
        $this->assertSame('LSL', $data['currency']);
        $this->assertSame(['layout' => 'Theatre', 'has_stage' => true], (array) $data['attributes']);
        $this->assertSame('Conference Hall', $data['type']['name']);
    }

    public function testCustomFieldValuesAreValidated(): void
    {
        $response = $this->hall(['attributes' => ['layout' => 'Disco']]);
        $this->assertApiError($response, 422, 'VALIDATION_FAILED');
        $this->assertArrayHasKey('attributes.layout', $this->json($response)['errors']);

        $vehicle = $this->api('post', 'resources', $this->t['token'], [
            'branch_id' => $this->mainBranch, 'resource_type_id' => $this->types['vehicle']['id'], 'name' => 'Minibus', 'code' => 'BUS1',
        ]);
        $this->assertArrayHasKey('attributes.registration', $this->json($vehicle)['errors'] ?? []);
    }

    public function testCodesAreUniqueAcrossBranches(): void
    {
        $this->hall()->assertStatus(201);
        $this->assertApiError($this->hall(['branch_id' => $this->secondBranch, 'name' => 'Other']), 409, 'RESOURCE_CODE_TAKEN');
    }

    public function testOnlyQuantityResourcesHaveMultipleUnits(): void
    {
        $this->assertApiError($this->hall(['quantity' => 3]), 422);
        $this->api('post', 'resources', $this->t['token'], [
            'branch_id' => $this->mainBranch, 'resource_type_id' => $this->types['equipment']['id'], 'name' => 'Chairs', 'code' => 'CHR', 'quantity' => 300,
        ])->assertStatus(201);
    }

    public function testOperatingHoursAreValidated(): void
    {
        $this->assertApiError($this->hall(['operating_hours' => ['mon' => ['open' => '18:00', 'close' => '08:00']]]), 422);
        $data = $this->expect($this->hall(['operating_hours' => ['mon' => ['open' => '08:00', 'close' => '24:00'], 'sun' => null]]), 201)['data'];
        $this->assertNull($data['operating_hours']['sun']);
    }

    public function testAmenitiesAreAttached(): void
    {
        $amenities = array_column($this->expect($this->api('get', 'amenities', $this->t['token']), 200)['data'], 'id', 'name');
        $data      = $this->expect($this->hall(['amenity_ids' => [$amenities['Wi-Fi'], $amenities['Projector']]]), 201)['data'];

        $this->assertEqualsCanonicalizing(['Wi-Fi', 'Projector'], array_column($data['amenities'], 'name'));
    }

    public function testBranchRestrictedStaffOnlySeeAndManageTheirBranch(): void
    {
        $this->hall()->assertStatus(201);
        $romaRoom = $this->expect($this->hall(['branch_id' => $this->secondBranch, 'code' => 'R1', 'name' => 'Roma Hall']), 201)['data'];

        $manager = $this->createUser($this->t['tenant'], 'branch_manager', 'mgr@res.test', [$this->secondBranch]);
        $list    = $this->expect($this->api('get', 'resources', $manager['token']), 200)['data'];

        $this->assertSame([$romaRoom['id']], array_column($list, 'id'));
        $this->assertApiError($this->hall(['code' => 'X1'], $manager['token']), 403);
    }

    public function testOtherTenantsResourcesAreInvisible(): void
    {
        $id    = $this->expect($this->hall(), 201)['data']['id'];
        $other = $this->createTenant('Other Venue');

        $this->assertApiError($this->api('get', "resources/{$id}", $other['token']), 404);
        $this->assertApiError($this->api('put', "resources/{$id}", $other['token'], ['name' => 'Mine']), 404);
        $this->assertSame([], $this->expect($this->api('get', 'resources', $other['token']), 200)['data']);

        // Cannot reference another tenant's type or branch either.
        $this->assertApiError($this->api('post', 'resources', $other['token'], [
            'branch_id' => $this->mainBranch, 'resource_type_id' => $this->types['conference-hall']['id'], 'name' => 'X', 'code' => 'X',
        ]), 422);
    }

    public function testDisabledModuleBlocksAllResourceRoutes(): void
    {
        $this->api('post', 'modules/resources/disable', $this->t['token'], ['cascade' => true])->assertStatus(200);

        $this->assertApiError($this->api('get', 'resources', $this->t['token']), 403, 'MODULE_DISABLED');
        $this->assertApiError($this->api('get', 'resource-calendar?from=2030-01-01&to=2030-01-07', $this->t['token']), 403, 'MODULE_DISABLED');
        $nav = array_column($this->expect($this->api('get', 'auth/me', $this->t['token']), 200)['data']['navigation'], 'key');
        $this->assertNotContains('resources', $nav);
    }

    public function testViewersCannotManage(): void
    {
        $staff = $this->createUser($this->t['tenant'], 'booking_officer', 'officer@res.test'); // has resource.view only
        $this->api('get', 'resources', $staff['token'])->assertStatus(200);
        $this->assertApiError($this->hall([], $staff['token']), 403, 'PERMISSION_DENIED');
    }

    public function testResourceTypeWithResourcesCannotBeDeleted(): void
    {
        $this->hall()->assertStatus(201);
        $this->assertApiError($this->api('delete', "resource-types/{$this->types['conference-hall']['id']}", $this->t['token']), 409, 'TYPE_IN_USE');
    }

    public function testCustomFieldDefinitionsAreValidated(): void
    {
        $this->assertApiError($this->api('post', 'resource-types', $this->t['token'], [
            'name' => 'Tent', 'custom_fields' => [['key' => 'Size!', 'label' => 'Size', 'type' => 'text']],
        ]), 422);
        $this->assertApiError($this->api('post', 'resource-types', $this->t['token'], [
            'name' => 'Tent', 'custom_fields' => [['key' => 'size', 'label' => 'Size', 'type' => 'select']],
        ]), 422);

        $type = $this->expect($this->api('post', 'resource-types', $this->t['token'], [
            'name' => 'Tent', 'category' => 'equipment', 'default_booking_mode' => 'quantity',
            'custom_fields' => [['key' => 'size', 'label' => 'Size', 'type' => 'select', 'options' => ['5x5', '10x10'], 'required' => true]],
        ]), 201)['data'];
        $this->assertSame('tent', $type['slug']);
        $this->assertTrue($type['custom_fields'][0]['required']);
    }

    public function testInstallHookRunsOnlyOnceAndKeepsEdits(): void
    {
        $id = $this->types['kitchen']['id'];
        $this->api('put', "resource-types/{$id}", $this->t['token'], ['name' => 'Main Kitchen'])->assertStatus(200);

        $this->api('post', 'modules/resources/disable', $this->t['token'], ['cascade' => true])->assertStatus(200);
        $this->api('post', 'modules/resources/enable', $this->t['token'])->assertStatus(200);

        $names = service('tenantContext')->runAs($this->t['tenant'], static fn () => array_column((new ResourceTypeModel())->findAll(), 'name'));
        $this->assertContains('Main Kitchen', $names);
        $this->assertNotContains('Kitchen', $names);
    }

    public function testPublicCatalogShowsOnlyPublicActiveResources(): void
    {
        $this->hall(['publicly_bookable' => true])->assertStatus(201);
        $this->hall(['code' => 'PRIV', 'name' => 'Private room'])->assertStatus(201);

        $data = $this->expect($this->api('get', "public/{$this->t['tenant']['slug']}/resources"), 200)['data'];
        $this->assertSame(['Grand Hall'], array_column($data, 'name'));
        $this->assertArrayNotHasKey('attributes', $data[0]);
    }

    public function testImagesCanBeReorderedSoAnyPhotoBecomesTheCover(): void
    {
        $id     = $this->expect($this->hall(['publicly_bookable' => true]), 201)['data']['id'];
        $prefix = 'uploads/tenants/' . $this->t['tenant']['id'] . '/resources/';
        service('tenantContext')->runAs($this->t['tenant'], static fn () => (new \App\Modules\Resources\Models\ResourceModel())
            ->update($id, ['images' => [$prefix . 'a.jpg', $prefix . 'b.jpg', $prefix . 'c.jpg']]));

        $data = $this->expect($this->api('put', "resources/{$id}/images/order", $this->t['token'], ['order' => [2, 0, 1]]), 200)['data'];
        $this->assertSame([$prefix . 'c.jpg', $prefix . 'a.jpg', $prefix . 'b.jpg'], $data['images']);
        $this->assertCount(3, $data['image_urls']);

        $public = $this->expect($this->api('get', "public/{$this->t['tenant']['slug']}/resources"), 200)['data'];
        $this->assertStringEndsWith('c.jpg', $public[0]['image_urls'][0]);

        foreach ([[0, 1], [0, 0, 1], [0, 1, 3], 'nope'] as $bad) {
            $this->api('put', "resources/{$id}/images/order", $this->t['token'], ['order' => $bad])->assertStatus(422);
        }
    }
}
