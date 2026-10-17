<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * php spark db:seed DatabaseSeeder   (development)
 * php spark db:seed PlatformSeeder   (production: catalog + plans only)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlatformSeeder::class);
        $this->call(DemoSeeder::class);
        $this->call(DemoOrganisationsSeeder::class);
        $this->call(DemoBusinessSeeder::class);
    }
}
