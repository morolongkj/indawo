<?php

namespace Tests\Feature;

use App\Modules\Organisations\Services\OrganisationService;
use App\Core\Exceptions\ValidationException;
use Tests\Support\TestCase;
use Tests\Support\TestUpload;

final class OrganisationHeroImageTest extends TestCase
{
    public function testUploadedHeroReplacesBannerAndCanBeRemoved(): void
    {
        $tenant = $this->createTenant('Hero Lodge');
        $this->expect($this->api('put', 'organisation/branding', $tenant['token'], ['banner_url' => 'https://images.example.test/old.jpg']), 200);
        $slug = $tenant['tenant']['slug'];
        $this->assertSame('https://images.example.test/old.jpg', $this->expect($this->api('get', "public/{$slug}/profile"), 200)['data']['hero_image_url']);

        $org = $this->asTenant($tenant, static fn (OrganisationService $s) => $s->uploadHero(TestUpload::fromContents(self::png(1600, 700), 'hero.png', 'image/png')));
        $path = $org['branding']['hero_image_path'];
        $this->assertStringStartsWith('uploads/tenants/' . $tenant['tenant']['id'] . '/branding/', $path);
        $this->assertTrue(service('storage')->public()->exists($path));
        $this->assertStringEndsWith($path, $this->expect($this->api('get', "public/{$slug}/profile"), 200)['data']['hero_image_url']);

        // Replacing deletes the previous file.
        $org = $this->asTenant($tenant, static fn (OrganisationService $s) => $s->uploadHero(TestUpload::fromContents(self::png(2000, 800), 'hero2.png', 'image/png')));
        $this->assertFalse(service('storage')->public()->exists($path));
        $newPath = $org['branding']['hero_image_path'];

        $org = $this->asTenant($tenant, static fn (OrganisationService $s) => $s->removeHero());
        $this->assertArrayNotHasKey('hero_image_path', $org['branding']);
        $this->assertFalse(service('storage')->public()->exists($newPath));
        $this->assertSame('https://images.example.test/old.jpg', $org['hero_image_url']);
    }

    public function testSmallOrNonImageFilesAreRejected(): void
    {
        $tenant = $this->createTenant('Hero Rules');
        foreach ([TestUpload::fromContents(self::png(640, 400), 'small.png', 'image/png'), TestUpload::pdf('hero.pdf')] as $file) {
            try {
                $this->asTenant($tenant, static fn (OrganisationService $s) => $s->uploadHero($file));
                $this->fail('Expected the upload to be rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('hero', $e->getErrors());
            }
        }
    }

    public function testHeroEndpointsRequireBrandingPermission(): void
    {
        $tenant = $this->createTenant('Hero Perms');
        $staff = $this->createUser($tenant['tenant'], 'staff', 'staff@hero-perms.test');
        $this->assertApiError($this->api('delete', 'organisation/hero', $staff['token']), 403);
    }

    private function asTenant(array $tenant, callable $callback): array
    {
        return service('tenantContext')->runAs($tenant['tenant'], static fn () => $callback(new OrganisationService(service('tenantContext'), service('audit'))));
    }

    /** Minimal valid PNG header of the given size (enough for MIME and dimension checks). */
    private static function png(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $idat = gzcompress(str_repeat("\0" . str_repeat("\0\0\0", 1), 1));

        return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0)) . $chunk('IDAT', $idat) . $chunk('IEND', '');
    }
}
