<?php

namespace App\Commands;

use App\Core\Help\ManualCatalog;
use App\Core\Help\ManualService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Writes every user manual as a PDF (all sections, no organisation branding) for offline distribution. */
final class GenerateManuals extends BaseCommand
{
    protected $group = 'Indawo';
    protected $name = 'indawo:manuals';
    protected $description = 'Generate the user manual PDFs for every role.';
    protected $usage = 'indawo:manuals [--out <directory>] [--only <manual>] [--url <https://app.example.com>]';
    protected $options = [
        '--out' => 'Output directory (default: ../docs/manuals)',
        '--only' => 'Generate one manual, e.g. receptionist',
        '--url' => 'Indawo address printed in the manuals (default: a placeholder when indawo.frontendUrl is localhost)',
    ];

    public function run(array $params): void
    {
        $out = rtrim((string) (CLI::getOption('out') ?? ROOTPATH . '../docs/manuals'), '/');
        if (! is_dir($out) && ! mkdir($out, 0775, true) && ! is_dir($out)) {
            CLI::error("Cannot create {$out}");

            return;
        }
        $only = CLI::getOption('only');
        $keys = $only ? [(string) $only] : ManualCatalog::keys();
        $url = CLI::getOption('url');
        if (! is_string($url) || $url === '') {
            $configured = config(\Config\Indawo::class)->frontendUrl;
            $url = in_array(parse_url($configured, PHP_URL_HOST), ['localhost', '127.0.0.1'], true) ? 'https://<your Indawo address>' : $configured;
        }
        $service = ManualService::make()->withOfflineUrl($url);
        foreach ($keys as $key) {
            if (ManualCatalog::manual($key) === null) {
                CLI::error("Unknown manual: {$key}");

                continue;
            }
            [$bytes, $name] = $service->offlinePdf($key);
            file_put_contents("{$out}/{$name}", $bytes);
            CLI::write(sprintf('  %-45s %6.0f KB', $name, strlen($bytes) / 1024), 'green');
        }
        CLI::write('Manuals written to ' . realpath($out));
    }
}
