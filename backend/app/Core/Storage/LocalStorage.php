<?php

namespace App\Core\Storage;

use RuntimeException;

/** Files on the server's own disk under a root directory. */
final class LocalStorage implements FileStorage
{
    public function __construct(private readonly string $root, private readonly string $baseUrl = '')
    {
    }

    public function putFile(string $path, string $sourceFile, string $mime): void
    {
        $target = $this->absolute($path);
        $dir = dirname($target);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Could not create the storage directory.');
        }
        if (! copy($sourceFile, $target)) {
            throw new RuntimeException('Could not store the file.');
        }
    }

    public function read(string $path): ?string
    {
        $file = $this->absolute($path);

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    public function exists(string $path): bool
    {
        return is_file($this->absolute($path));
    }

    public function delete(string $path): void
    {
        $file = $this->absolute($path);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function url(string $path): string
    {
        return $this->baseUrl !== '' ? rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/') : base_url($path);
    }

    public function name(): string
    {
        return 'local';
    }

    /** Absolute path for $path; used by the sync command. */
    public function absolute(string $path): string
    {
        StoragePath::assertSafe($path);

        return rtrim($this->root, '/\\') . DIRECTORY_SEPARATOR . ltrim($path, '/');
    }

    public function root(): string
    {
        return $this->root;
    }
}
