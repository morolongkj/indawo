<?php

namespace App\Commands;

use App\Core\Storage\FallbackStorage;
use App\Core\Storage\FileStorage;
use App\Core\Storage\LocalStorage;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Copies files still on local disk (writable/uploads and public/uploads)
 * into the configured object storage, keeping the same keys so database
 * paths stay valid. Safe to re-run: objects that already exist are skipped.
 */
final class SyncStorage extends BaseCommand
{
    protected $group = 'Indawo';
    protected $name = 'indawo:storage-sync';
    protected $description = 'Copy local uploads into the configured object storage.';
    protected $usage = 'indawo:storage-sync [--disk private|public|all] [--dry-run] [--delete-local]';
    protected $options = [
        '--disk' => 'private, public or all (default all)',
        '--dry-run' => 'List what would be copied without copying',
        '--delete-local' => 'Remove each local file after it is safely stored',
    ];

    public function run(array $params): void
    {
        $disk = (string) (CLI::getOption('disk') ?? 'all');
        $dryRun = CLI::getOption('dry-run') !== null;
        $deleteLocal = CLI::getOption('delete-local') !== null;
        $storage = service('storage');

        $targets = [];
        if (in_array($disk, ['private', 'all'], true)) {
            $targets['private'] = [$storage->private(), $storage->localPrivate()];
        }
        if (in_array($disk, ['public', 'all'], true)) {
            $targets['public'] = [$storage->public(), $storage->localPublic()];
        }
        if ($targets === []) {
            CLI::error('Unknown --disk. Use private, public or all.');

            return;
        }

        foreach ($targets as $name => [$target, $local]) {
            $remote = $target instanceof FallbackStorage ? $target->primary() : $target;
            if ($remote instanceof LocalStorage) {
                CLI::write("{$name}: object storage is not configured for this disk; nothing to do.", 'yellow');

                continue;
            }
            $this->sync($name, $remote, $local, $dryRun, $deleteLocal);
        }
    }

    private function sync(string $name, FileStorage $remote, LocalStorage $local, bool $dryRun, bool $deleteLocal): void
    {
        $root = rtrim($local->root(), '/\\') . DIRECTORY_SEPARATOR . 'uploads';
        if (! is_dir($root)) {
            CLI::write("{$name}: no local uploads.");

            return;
        }
        $copied = $skipped = $failed = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getFilename() === 'index.html' || str_starts_with($file->getFilename(), '.')) {
                continue;
            }
            $key = 'uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            try {
                if ($remote->exists($key)) {
                    $skipped++;
                } elseif ($dryRun) {
                    CLI::write("  would copy {$key}");
                    $copied++;
                } else {
                    $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname()) ?: 'application/octet-stream';
                    $remote->putFile($key, $file->getPathname(), $mime);
                    $copied++;
                }
                if ($deleteLocal && ! $dryRun && $remote->exists($key)) {
                    $local->delete($key);
                }
            } catch (\Throwable $e) {
                $failed++;
                CLI::error("  {$key}: " . $e->getMessage());
            }
        }
        CLI::write(sprintf('%s → %s: %s %d, already stored %d, failed %d.', $name, $remote->name(), $dryRun ? 'would copy' : 'copied', $copied, $skipped, $failed), $failed > 0 ? 'red' : 'green');
    }
}
