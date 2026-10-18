<?php

namespace App\Core\Storage;

/**
 * Writes to the primary store; reads fall back to local disk for files
 * uploaded before the switch to object storage. Deletes clear both.
 */
final class FallbackStorage implements FileStorage
{
    public function __construct(private readonly FileStorage $primary, private readonly LocalStorage $local)
    {
    }

    public function putFile(string $path, string $sourceFile, string $mime): void
    {
        $this->primary->putFile($path, $sourceFile, $mime);
    }

    public function read(string $path): ?string
    {
        return $this->primary->read($path) ?? $this->local->read($path);
    }

    public function exists(string $path): bool
    {
        return $this->primary->exists($path) || $this->local->exists($path);
    }

    public function delete(string $path): void
    {
        $this->primary->delete($path);
        $this->local->delete($path);
    }

    public function url(string $path): string
    {
        // A cheap disk check (no network call per image): files still on
        // local disk are served from there until the sync removes them.
        return $this->local->exists($path) ? $this->local->url($path) : $this->primary->url($path);
    }

    public function name(): string
    {
        return $this->primary->name() . '+local';
    }

    public function primary(): FileStorage
    {
        return $this->primary;
    }
}
