<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace Database\Factories;

use App\Models\BookingPolicy;
use App\Models\FacilityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingPolicy>
 */
class BookingPolicyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'facility_category_id' => FacilityCategory::factory(),
            ...BookingPolicy::DEFAULT_RULES,
        ];
    }
}
