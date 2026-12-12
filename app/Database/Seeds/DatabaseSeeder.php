<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Master Database Seeder — Seeds ONLY essential system roles, permissions,
 * settings, categories, and help FAQs (zero sample users or sample events).
 */
class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call(CoreRBACSeeder::class);
    }
}
