<?php

namespace App\Core\Storage;

/**
 * A place to keep uploaded files. Paths are relative keys such as
 * "uploads/tenants/<id>/documents/2026/10/<random>.pdf"; the same key is
 * stored in the database whichever driver holds the bytes.
 */
interface FileStorage
{
    /** Copies a local file (e.g. an upload's temp file) to $path. */
    public function putFile(string $path, string $sourceFile, string $mime): void;

    /** File contents, or null when the file does not exist. */
    public function read(string $path): ?string;

    public function exists(string $path): bool;

    public function delete(string $path): void;

    /** Public URL (public disk only). */
    public function url(string $path): string;

    /** Short driver name for diagnostics. */
    public function name(): string;
}
