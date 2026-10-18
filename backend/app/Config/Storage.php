<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * File storage. Override from .env with the "storage." prefix, e.g.
 *
 *   storage.driver          = s3
 *   storage.s3Endpoint      = https://<account>.r2.cloudflarestorage.com
 *   storage.s3Region        = auto
 *   storage.s3Bucket        = indawo-private
 *   storage.s3Key           = ...
 *   storage.s3Secret        = ...
 *
 * "local" keeps private files under writable/ and public images under
 * public/. "s3" sends private files (documents, payment proofs,
 * housekeeping evidence) to any S3-compatible bucket: AWS S3, Cloudflare R2,
 * Backblaze B2, Wasabi, DigitalOcean Spaces or MinIO. Public images
 * (logos, resource photos, adverts) also move to object storage when
 * s3PublicBucket and publicUrl are set; otherwise they stay on local disk.
 */
class Storage extends BaseConfig
{
    /** local | s3 */
    public string $driver = 'local';

    /** Full endpoint URL, e.g. https://s3.af-south-1.amazonaws.com. Empty = AWS for s3Region. */
    public string $s3Endpoint = '';

    public string $s3Region = 'us-east-1';

    /** Private bucket (never public). */
    public string $s3Bucket = '';

    /** Optional publicly readable bucket for images; leave empty to keep public files local. */
    public string $s3PublicBucket = '';

    public string $s3Key = '';

    public string $s3Secret = '';

    /** Path-style URLs (https://endpoint/bucket/key). Needed for MinIO and most non-AWS providers. */
    public bool $s3PathStyle = true;

    /** Optional key prefix inside the buckets, e.g. "production". */
    public string $s3Prefix = '';

    /** Ask the provider to encrypt objects at rest (AES256). */
    public bool $s3ServerSideEncryption = false;

    /** Public base URL (CDN or bucket website) for the public bucket, e.g. https://cdn.example.com. */
    public string $publicUrl = '';

    /** Request timeout in seconds. */
    public int $timeout = 30;

    /**
     * Keep serving files that are still on local disk when the object store
     * does not have them yet, so a deployment can switch to s3 before
     * `php spark indawo:storage-sync` has copied everything.
     */
    public bool $localFallback = true;
}
