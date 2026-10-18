<?php

namespace App\Core\Storage;

use RuntimeException;

/**
 * Minimal S3-compatible object storage client (PUT / GET / HEAD / DELETE)
 * signed with AWS Signature Version 4. No SDK dependency, so it runs on
 * shared hosting. Works with AWS S3, Cloudflare R2, Backblaze B2, Wasabi,
 * DigitalOcean Spaces and MinIO.
 */
final class S3Storage implements FileStorage
{
    private const EMPTY_HASH = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    /** @var callable|null test seam: fn(string $method, string $url, array $headers, string $body): array{int, string} */
    private $transport;

    public function __construct(
        private readonly string $bucket,
        private readonly string $region,
        private readonly string $key,
        private readonly string $secret,
        private readonly string $endpoint = '',
        private readonly bool $pathStyle = true,
        private readonly string $prefix = '',
        private readonly bool $serverSideEncryption = false,
        private readonly string $publicUrl = '',
        private readonly int $timeout = 30,
        ?callable $transport = null,
    ) {
        if ($bucket === '' || $key === '' || $secret === '') {
            throw new RuntimeException('S3 storage needs a bucket, access key and secret.');
        }
        $this->transport = $transport;
    }

    public function putFile(string $path, string $sourceFile, string $mime): void
    {
        $body = file_get_contents($sourceFile);
        if ($body === false) {
            throw new RuntimeException('Could not read the file to upload.');
        }
        $headers = ['content-type' => $mime ?: 'application/octet-stream'];
        if ($this->serverSideEncryption) {
            $headers['x-amz-server-side-encryption'] = 'AES256';
        }
        [$status, $response] = $this->request('PUT', $path, $headers, $body);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Object storage rejected the upload (HTTP ' . $status . '): ' . $this->errorCode($response));
        }
    }

    public function read(string $path): ?string
    {
        [$status, $body] = $this->request('GET', $path);
        if ($status === 404) {
            return null;
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Object storage read failed (HTTP ' . $status . '): ' . $this->errorCode($body));
        }

        return $body;
    }

    public function exists(string $path): bool
    {
        [$status] = $this->request('HEAD', $path);
        if ($status === 404) {
            return false;
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Object storage check failed (HTTP ' . $status . ').');
        }

        return true;
    }

    public function delete(string $path): void
    {
        [$status, $body] = $this->request('DELETE', $path);
        if (($status < 200 || $status >= 300) && $status !== 404) {
            throw new RuntimeException('Object storage delete failed (HTTP ' . $status . '): ' . $this->errorCode($body));
        }
    }

    public function url(string $path): string
    {
        if ($this->publicUrl !== '') {
            return rtrim($this->publicUrl, '/') . '/' . $this->encodePath($this->objectKey($path));
        }

        return $this->objectUrl($path);
    }

    public function name(): string
    {
        return 's3:' . $this->bucket;
    }

    /**
     * SigV4 Authorization header for a request. Public for tests.
     *
     * @param array<string, string> $headers lower-case names; must include host, x-amz-date and x-amz-content-sha256
     */
    public static function authorization(string $method, string $canonicalUri, string $canonicalQuery, array $headers, string $payloadHash, string $region, string $key, string $secret, string $service = 's3'): string
    {
        ksort($headers);
        $canonicalHeaders = '';
        foreach ($headers as $name => $value) {
            $canonicalHeaders .= strtolower($name) . ':' . trim(preg_replace('/\s+/', ' ', $value)) . "\n";
        }
        $signedHeaders = implode(';', array_map('strtolower', array_keys($headers)));
        $canonical = implode("\n", [$method, $canonicalUri, $canonicalQuery, $canonicalHeaders, $signedHeaders, $payloadHash]);

        $amzDate = $headers['x-amz-date'];
        $date = substr($amzDate, 0, 8);
        $scope = "{$date}/{$region}/{$service}/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonical);

        $signingKey = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', $service, hash_hmac('sha256', $region, hash_hmac('sha256', $date, 'AWS4' . $secret, true), true), true), true);
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        return "AWS4-HMAC-SHA256 Credential={$key}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
    }

    // ---------------------------------------------------------------------

    /** @return array{int, string} */
    private function request(string $method, string $path, array $headers = [], string $body = ''): array
    {
        $url = $this->objectUrl($path);
        $parts = parse_url($url);
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $payloadHash = $body === '' ? self::EMPTY_HASH : hash('sha256', $body);
        $headers = [
            ...array_change_key_case($headers),
            'host' => $host,
            'x-amz-date' => gmdate('Ymd\THis\Z'),
            'x-amz-content-sha256' => $payloadHash,
        ];
        $headers['authorization'] = self::authorization($method, $parts['path'] ?? '/', '', $headers, $payloadHash, $this->region, $this->key, $this->secret);

        if ($this->transport !== null) {
            return ($this->transport)($method, $url, $headers, $body);
        }

        $curl = curl_init($url);
        $lines = [];
        foreach ($headers as $name => $value) {
            if ($name !== 'host') {
                $lines[] = $name . ': ' . $value;
            }
        }
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ]);
        if ($method === 'PUT') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        if ($response === false) {
            throw new RuntimeException('Object storage is unreachable: ' . $error);
        }

        return [$status, (string) $response];
    }

    private function objectUrl(string $path): string
    {
        $key = $this->encodePath($this->objectKey($path));
        $endpoint = rtrim($this->endpoint !== '' ? $this->endpoint : "https://s3.{$this->region}.amazonaws.com", '/');
        if ($this->pathStyle) {
            return "{$endpoint}/" . rawurlencode($this->bucket) . "/{$key}";
        }
        $parts = parse_url($endpoint);

        return ($parts['scheme'] ?? 'https') . '://' . $this->bucket . '.' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . "/{$key}";
    }

    private function objectKey(string $path): string
    {
        StoragePath::assertSafe($path);

        return ($this->prefix !== '' ? trim($this->prefix, '/') . '/' : '') . $path;
    }

    private function encodePath(string $key): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    private function errorCode(string $body): string
    {
        return preg_match('#<Code>([^<]+)</Code>#', $body, $m) ? $m[1] : 'unknown error';
    }
}
