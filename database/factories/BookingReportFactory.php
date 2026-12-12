<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace Database\Factories;

use App\Models\BookingReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingReport>
 */
class BookingReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'created_by_id' => User::factory()->state(['is_facility_staff' => true]),
            'starts_on' => today()->subDays(6),
            'ends_on' => today(),
            'generated_at' => now(),
            'results' => [
                'summary' => ['total' => 0, 'confirmed' => 0, 'cancelled' => 0, 'no_show' => 0, 'checked_in' => 0],
                'facilities' => [],
                'rows' => [],
            ],
        ];
    }
}
