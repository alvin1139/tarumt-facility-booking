<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace Database\Factories;

use App\Models\AttendanceDemoSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceDemoSession>
 */
class AttendanceDemoSessionFactory extends Factory
{
    /**
     * Define the model's default state: demo attendance mode that is still on.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'started_by_id' => User::factory()->state(['is_facility_staff' => true]),
            'started_at' => now(),
        ];
    }

    /** A demo session that has already been turned off. */
    public function ended(): static
    {
        return $this->state([
            'ended_by_id' => User::factory()->state(['is_facility_staff' => true]),
            'ended_at' => now(),
        ]);
    }
}
