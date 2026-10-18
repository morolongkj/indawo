<?php

namespace Tests\Feature;

use App\Core\Help\ManualCatalog;
use Tests\Support\TestCase;

final class UserManualsTest extends TestCase
{
    public function testEveryRoleTemplateHasAManualAndEverySectionExists(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(config(\Config\Indawo::class)->roleTemplates), array_keys(ManualCatalog::ROLES))));
        foreach (ManualCatalog::keys() as $key) {
            foreach (ManualCatalog::manual($key)['sections'] as $section) {
                $this->assertArrayHasKey($section, ManualCatalog::SECTIONS, "{$key} uses unknown section {$section}");
                $this->assertFileExists(APPPATH . "Views/manuals/sections/{$section}.php");
            }
        }
    }

    public function testAdminsSeeEveryRoleManualAndDownloadPdfs(): void
    {
        $tenant = $this->createTenant('Manual Lodge');
        $roles = $this->expect($this->api('get', 'help/manuals', $tenant['token']), 200)['data']['roles'];
        $this->assertSame(array_keys(ManualCatalog::ROLES), array_column($roles, 'key'));

        foreach (['help/manuals/receptionist', 'help/manuals/mine'] as $path) {
            $response = $this->api('get', $path, $tenant['token']);
            $response->assertStatus(200);
            $this->assertSame('application/pdf', $response->response()->getHeaderLine('Content-Type'));
            $this->assertStringStartsWith('%PDF-', (string) $response->response()->getBody());
        }
        $this->assertApiError($this->api('get', 'help/manuals/not_a_role', $tenant['token']), 404);
    }

    public function testStaffGetOnlyTheirOwnRoleManual(): void
    {
        $tenant = $this->createTenant('Manual Staff');
        $housekeeper = $this->createUser($tenant['tenant'], 'housekeeper', 'cleaner@manual-staff.test');

        $roles = $this->expect($this->api('get', 'help/manuals', $housekeeper['token']), 200)['data']['roles'];
        $this->assertSame(['housekeeper'], array_column($roles, 'key'));
        $this->assertTrue($roles[0]['yours']);

        $this->api('get', 'help/manuals/housekeeper', $housekeeper['token'])->assertStatus(200);
        $this->api('get', 'help/manuals/mine', $housekeeper['token'])->assertStatus(200);
        $this->assertApiError($this->api('get', 'help/manuals/finance_officer', $housekeeper['token']), 403);
        $this->assertApiError($this->api('get', 'help/manuals/mine'), 401);
    }

    public function testPlatformManualNeedsAPlatformAdmin(): void
    {
        $tenant = $this->createTenant('Manual Platform');
        $response = $this->api('get', 'platform/help/manual', $this->platformToken());
        $response->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', (string) $response->response()->getBody());
        $this->assertApiError($this->api('get', 'platform/help/manual', $tenant['token']), 401);
    }
}
