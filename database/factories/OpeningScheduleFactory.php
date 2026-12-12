<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace Database\Factories;

use App\Models\Facility;
use App\Models\OpeningSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OpeningSchedule>
 */
class OpeningScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'facility_id' => Facility::factory(),
            'day_of_week' => 1,
            'opens_at' => '09:00:00',
            'closes_at' => '18:00:00',
        ];
    }
}
