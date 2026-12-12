<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingPolicy;
use App\Models\Facility;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'BK-'.Str::ulid(),
            'booking_code' => $this->faker->unique()->numerify('######'),
            'user_id' => User::factory(),
            'facility_id' => Facility::factory(),
            'booking_policy_id' => static function (array $attributes): ?int {
                if ($attributes['facility_id'] === null) {
                    return null;
                }

                $facility = Facility::withTrashed()->findOrFail($attributes['facility_id']);

                return BookingPolicy::query()->firstOrCreate([
                    'facility_category_id' => $facility->facility_category_id,
                ])->id;
            },
            'starts_at' => now()->addDay()->setTime(9, 0),
            'ends_at' => static fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['starts_at'])->addHour(),
            'status' => BookingStatus::Confirmed,
        ];
    }
}
