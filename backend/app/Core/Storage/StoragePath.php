<?php

namespace App\Core\Storage;

use InvalidArgumentException;

final class StoragePath
{
    /** Rejects traversal, absolute paths and control characters. */
    public static function assertSafe(string $path): void
    {
        if ($path === '' || str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/[\x00-\x1F]/', $path)) {
            throw new InvalidArgumentException('Unsafe storage path.');
        }
    }

    /** True when $path is a safe key inside $prefix (e.g. this tenant's folder). */
    public static function within(?string $path, string $prefix): bool
    {
        return is_string($path) && $path !== '' && str_starts_with($path, $prefix) && ! str_contains($path, '..');
    }
}
