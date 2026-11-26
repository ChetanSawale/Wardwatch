<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Note: no login in v1, so no users are seeded. The users table
     * stays as Laravel's default for a later auth step.
     */
    public function run(): void
    {
        $this->call([
            WardSeeder::class,
            IssueSeeder::class,
            WeeklyReportSeeder::class,
        ]);
    }
}
