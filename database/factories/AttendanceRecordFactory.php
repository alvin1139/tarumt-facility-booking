<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory()->state(fn (): array => ['starts_at' => now()->subHour()]),
            'status' => AttendanceStatus::CheckedIn,
            'checked_in_at' => static fn (array $attributes): CarbonImmutable => Booking::withTrashed()
                ->findOrFail($attributes['booking_id'])->starts_at,
            'checked_in_by_id' => User::factory()->state(['is_facility_staff' => true]),
        ];
    }

    public function checkedOut(): static
    {
        return $this->state([
            'status' => AttendanceStatus::CheckedOut,
            'checked_out_at' => static fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['checked_in_at'])->addHour(),
            'checked_out_by_id' => User::factory()->state(['is_facility_staff' => true]),
        ]);
    }

    public function noShow(): static
    {
        return $this->state([
            'status' => AttendanceStatus::NoShow,
            'checked_in_at' => null,
            'checked_in_by_id' => null,
            'missed_at' => static function (array $attributes): CarbonImmutable {
                $booking = Booking::withTrashed()->with('policy')->findOrFail($attributes['booking_id']);

                return $booking->no_show_at ?? $booking->checkInDeadline();
            },
        ]);
    }
}
