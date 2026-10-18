<?php

namespace Tests\Unit;

use App\Core\Storage\FallbackStorage;
use App\Core\Storage\LocalStorage;
use App\Core\Storage\S3Storage;
use App\Core\Storage\StoragePath;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

final class StorageTest extends CIUnitTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/indawo-storage-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    public function testSignatureMatchesTheAwsSigV4ExampleRequest(): void
    {
        // "GET Object" example from the AWS Signature Version 4 documentation.
        $authorization = S3Storage::authorization('GET', '/test.txt', '', [
            'host' => 'examplebucket.s3.amazonaws.com',
            'range' => 'bytes=0-9',
            'x-amz-content-sha256' => 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
            'x-amz-date' => '20130524T000000Z',
        ], 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', 'us-east-1', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');

        $this->assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41',
            $authorization,
        );
    }

    public function testS3ClientBuildsSignedObjectRequests(): void
    {
        $objects = [];
        $calls = [];
        $transport = static function (string $method, string $url, array $headers, string $body) use (&$objects, &$calls): array {
            $calls[] = [$method, $url, $headers];
            return match ($method) {
                'PUT' => [200, $objects[$url] = $body],
                'GET' => isset($objects[$url]) ? [200, $objects[$url]] : [404, '<Error><Code>NoSuchKey</Code></Error>'],
                'HEAD' => [isset($objects[$url]) ? 200 : 404, ''],
                'DELETE' => (function () use (&$objects, $url) { unset($objects[$url]); return [204, '']; })(),
            };
        };
        $s3 = new S3Storage('docs', 'auto', 'KEY', 'SECRET', 'https://acc.r2.cloudflarestorage.com', true, 'prod', true, '', 30, $transport);
        $source = $this->root . '/in.pdf';
        file_put_contents($source, '%PDF-1.4 test');

        $s3->putFile('uploads/tenants/t1/documents/a b.pdf', $source, 'application/pdf');
        [$method, $url, $headers] = $calls[0];
        $this->assertSame('PUT', $method);
        $this->assertSame('https://acc.r2.cloudflarestorage.com/docs/prod/uploads/tenants/t1/documents/a%20b.pdf', $url);
        $this->assertSame('application/pdf', $headers['content-type']);
        $this->assertSame('AES256', $headers['x-amz-server-side-encryption']);
        $this->assertSame(hash('sha256', '%PDF-1.4 test'), $headers['x-amz-content-sha256']);
        $this->assertStringStartsWith('AWS4-HMAC-SHA256 Credential=KEY/', $headers['authorization']);
        $this->assertStringContainsString('/auto/s3/aws4_request', $headers['authorization']);

        $this->assertSame('%PDF-1.4 test', $s3->read('uploads/tenants/t1/documents/a b.pdf'));
        $this->assertTrue($s3->exists('uploads/tenants/t1/documents/a b.pdf'));
        $this->assertNull($s3->read('uploads/missing.pdf'));
        $s3->delete('uploads/tenants/t1/documents/a b.pdf');
        $this->assertFalse($s3->exists('uploads/tenants/t1/documents/a b.pdf'));
    }

    public function testVirtualHostedUrlsAndPublicCdnUrls(): void
    {
        $urls = [];
        $transport = static function (string $method, string $url) use (&$urls): array { $urls[] = $url; return [200, '']; };
        $s3 = new S3Storage('media', 'af-south-1', 'K', 'S', '', false, '', false, 'https://cdn.example.test/', 30, $transport);
        $s3->exists('uploads/a.png');

        $this->assertSame('https://media.s3.af-south-1.amazonaws.com/uploads/a.png', $urls[0]);
        $this->assertSame('https://cdn.example.test/uploads/a.png', $s3->url('uploads/a.png'));
    }

    public function testFallbackReadsLegacyLocalFilesAndWritesToPrimary(): void
    {
        mkdir($this->root . '/primary');
        mkdir($this->root . '/local/uploads', 0775, true);
        file_put_contents($this->root . '/local/uploads/old.txt', 'legacy');
        $primary = new LocalStorage($this->root . '/primary', 'https://cdn.test');
        $storage = new FallbackStorage($primary, new LocalStorage($this->root . '/local', 'https://app.test'));

        $this->assertSame('legacy', $storage->read('uploads/old.txt'));
        $this->assertSame('https://app.test/uploads/old.txt', $storage->url('uploads/old.txt'));

        $storage->putFile('uploads/new.txt', $this->root . '/local/uploads/old.txt', 'text/plain');
        $this->assertTrue($primary->exists('uploads/new.txt'));
        $this->assertSame('https://cdn.test/uploads/new.txt', $storage->url('uploads/new.txt'));

        $storage->delete('uploads/old.txt');
        $this->assertNull($storage->read('uploads/old.txt'));
    }

    public function testUnsafePathsAreRejected(): void
    {
        $this->assertTrue(StoragePath::within('uploads/tenants/t1/documents/x.pdf', 'uploads/tenants/t1/'));
        $this->assertFalse(StoragePath::within('uploads/tenants/t1/../t2/x.pdf', 'uploads/tenants/t1/'));
        $this->assertFalse(StoragePath::within('uploads/tenants/t2/x.pdf', 'uploads/tenants/t1/'));

        $this->expectException(InvalidArgumentException::class);
        (new LocalStorage($this->root))->read('../etc/passwd');
    }
}
