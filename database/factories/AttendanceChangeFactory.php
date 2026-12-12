<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace Database\Factories;

use App\Models\AttendanceChange;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceChange>
 */
class AttendanceChangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_record_id' => AttendanceRecord::factory(),
            'staff_id' => User::factory()->state(['is_facility_staff' => true]),
            'action' => 'checked_in',
            'before' => null,
            'after' => static fn (array $attributes): array => AttendanceRecord::withTrashed()
                ->findOrFail($attributes['attendance_record_id'])->snapshot(),
        ];
    }
}
