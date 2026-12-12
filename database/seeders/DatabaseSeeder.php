<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the initial data the system needs: the facility categories and one booking policy for each category.
     * Staff accounts are created with `php artisan facility:staff`, so no account with a known password is seeded.
     */
    public function run(): void
    {
        $this->call([
            FacilityCategorySeeder::class,
            BookingPolicySeeder::class,
        ]);
    }
}
