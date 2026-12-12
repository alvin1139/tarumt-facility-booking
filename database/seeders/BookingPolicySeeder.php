<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace Database\Seeders;

use App\Models\BookingPolicy;
use App\Models\FacilityCategory;
use Illuminate\Database\Seeder;

class BookingPolicySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        FacilityCategory::query()->select('id')->eachById(function (FacilityCategory $category): void {
            BookingPolicy::query()->firstOrCreate(['facility_category_id' => $category->id]);
        });
    }
}
