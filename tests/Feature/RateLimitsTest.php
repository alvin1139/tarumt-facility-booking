<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_calls_between_modules_do_not_use_up_the_sign_in_attempts(): void
    {
        for ($call = 1; $call <= 20; $call++) {
            $this->getJson('/api/v1/bookings/confirmed-slots')->assertUnauthorized();
        }

        $attempt = ['email' => 'nobody@example.test', 'password' => 'not-the-password'];
        for ($try = 1; $try <= 8; $try++) {
            $this->post(route('facility.login.store'), $attempt)->assertRedirect(route('login'));
        }

        $this->post(route('facility.login.store'), $attempt)->assertTooManyRequests();
    }

    public function test_each_web_service_keeps_its_own_limit(): void
    {
        for ($call = 1; $call <= 60; $call++) {
            $this->getJson('/api/v1/bookings/confirmed-slots')->assertUnauthorized();
        }
        $this->getJson('/api/v1/bookings/confirmed-slots')->assertTooManyRequests();

        $this->getJson('/api/v1/facilities/availability')->assertUnauthorized();
        $this->postJson('/api/v1/bookings/no-show')->assertUnauthorized();
        $this->getJson('/api/v1/attendance/records')->assertUnauthorized();
    }

    public function test_check_ins_do_not_use_up_the_limit_for_processing_missed_bookings(): void
    {
        $this->actingAs(User::factory()->create(['is_facility_staff' => true]));

        for ($try = 1; $try <= 10; $try++) {
            $this->assertNotSame(429, $this->post(route('attendance.check-in'), ['reference' => 'wrong'])->getStatusCode());
        }

        $this->post(route('attendance.process-missed'))->assertRedirect();
    }
}
