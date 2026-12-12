<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace Database\Factories;

use App\Models\Facility;
use App\Models\UnavailablePeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnavailablePeriod>
 */
class UnavailablePeriodFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->toImmutable()->addDay()->setTime(12, 0);

        return [
            'facility_id' => Facility::factory(),
            'starts_at' => $start,
            'ends_at' => $start->addHour(),
            'reason' => 'Scheduled maintenance',
        ];
    }
}
