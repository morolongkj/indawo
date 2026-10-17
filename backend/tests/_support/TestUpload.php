<?php

namespace Tests\Support;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * UploadedFile for CLI tests: PHP's is_uploaded_file()/move_uploaded_file()
 * only accept real HTTP uploads, so this copies a fixture file instead.
 */
final class TestUpload extends UploadedFile
{
    public static function fromContents(string $contents, string $name, string $mime): self
    {
        $path = tempnam(sys_get_temp_dir(), 'indawo-upload-');
        file_put_contents($path, $contents);

        return new self($path, $name, $mime, strlen($contents), UPLOAD_ERR_OK);
    }

    public function isValid(): bool
    {
        return is_file($this->path) && $this->error === UPLOAD_ERR_OK;
    }

    public function move(string $targetPath, ?string $name = null, bool $overwrite = false)
    {
        $targetPath = rtrim($targetPath, '/') . '/';
        $name ??= $this->getName();
        copy($this->path, $targetPath . $name);
        $this->path = $targetPath . $name;
        $this->hasMoved = true;

        return true;
    }

    public static function pdf(string $name = 'proof.pdf'): self
    {
        return self::fromContents("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", $name, 'application/pdf');
    }
}
