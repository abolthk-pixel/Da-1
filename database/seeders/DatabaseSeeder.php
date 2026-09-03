<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with the complete demo dataset
     * (admin + 12 teachers + 261 students + all enterprise modules).
     * Assumes a freshly migrated database — run: php artisan migrate:fresh --seed
     */
    public function run(): void
    {
        $this->call(FullDataSeeder::class);
    }
}
