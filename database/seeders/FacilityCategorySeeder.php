<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace Database\Seeders;

use App\Models\FacilityCategory;
use Illuminate\Database\Seeder;

class FacilityCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (['Sports Facility', 'Discussion Room', 'Seminar Room'] as $name) {
            FacilityCategory::firstOrCreate(['name' => $name]);
        }
    }
}
