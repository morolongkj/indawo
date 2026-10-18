<?php

namespace App\Core\Storage;

use Config\Storage as StorageConfig;

/**
 * Two disks:
 *   private — documents, payment proofs, housekeeping evidence; streamed only
 *             through authorised endpoints (local root: writable/)
 *   public  — logos, resource photos, adverts; linked directly (local root: public/)
 */
final class StorageManager
{
    /** @var array<string, FileStorage> */
    private array $disks = [];

    public function __construct(private readonly StorageConfig $config)
    {
    }

    public function private(): FileStorage
    {
        return $this->disks['private'] ??= $this->build(false);
    }

    public function public(): FileStorage
    {
        return $this->disks['public'] ??= $this->build(true);
    }

    /** Public URL for a stored public file; non-upload paths (bundled assets) stay on the app. */
    public function publicUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return str_starts_with($path, 'uploads/') ? $this->public()->url($path) : base_url($path);
    }

    public function localPrivate(): LocalStorage
    {
        return new LocalStorage(WRITEPATH);
    }

    public function localPublic(): LocalStorage
    {
        return new LocalStorage(FCPATH);
    }

    private function build(bool $public): FileStorage
    {
        $local = $public ? $this->localPublic() : $this->localPrivate();
        $bucket = $public ? $this->config->s3PublicBucket : $this->config->s3Bucket;
        if ($this->config->driver !== 's3' || $bucket === '' || ($public && $this->config->publicUrl === '')) {
            return $local;
        }
        $s3 = new S3Storage(
            $bucket,
            $this->config->s3Region,
            $this->config->s3Key,
            $this->config->s3Secret,
            $this->config->s3Endpoint,
            $this->config->s3PathStyle,
            $this->config->s3Prefix,
            $this->config->s3ServerSideEncryption,
            $public ? $this->config->publicUrl : '',
            $this->config->timeout,
        );

        return $this->config->localFallback ? new FallbackStorage($s3, $local) : $s3;
    }
}
