<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\BookingPolicy;
use App\Models\FacilityCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_creates_the_categories_and_a_default_policy_for_each_without_accounts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['Sports Facility', 'Discussion Room', 'Seminar Room'],
            FacilityCategory::query()->pluck('name')->all(),
        );
        $this->assertSame(3, BookingPolicy::query()->count());
        FacilityCategory::query()->each(function (FacilityCategory $category): void {
            $policy = BookingPolicy::query()->where('facility_category_id', $category->id)->sole();
            $this->assertSame(120, $policy->max_duration_minutes);
            $this->assertSame(14, $policy->max_advance_days);
            $this->assertSame(3, $policy->max_active_bookings);
            $this->assertSame(15, $policy->check_in_grace_minutes);
        });
        $this->assertSame(0, User::query()->count());
    }
}
