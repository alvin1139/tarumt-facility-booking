<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Facility>
 */
class FacilityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'location' => fake()->streetName(),
            'capacity' => fake()->numberBetween(1, 50),
            'facility_category_id' => FacilityCategory::factory(),
        ];
    }
}
