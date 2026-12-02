<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            SubscriptionTierSeeder::class,
            AdminUserSeeder::class,
            CategorySeeder::class,
            TemplateSeeder::class,
        ]);
    }
}
