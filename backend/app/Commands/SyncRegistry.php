<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Syncs module manifests (modules, permissions, features) into the database.
 * Run after every deploy: php spark indawo:sync
 */
class SyncRegistry extends BaseCommand
{
    protected $group       = 'Indawo';
    protected $name        = 'indawo:sync';
    protected $description = 'Sync the module registry (modules, permissions, features) to the database.';

    public function run(array $params)
    {
        service('moduleRegistry')->sync();
        $count = count(service('moduleRegistry')->all());
        CLI::write("Module registry synced ({$count} modules).", 'green');
    }
}
