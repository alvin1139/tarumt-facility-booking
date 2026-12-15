<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_sees_their_name_and_a_student_badge_in_the_header(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Siti Student']));

        $this->get(route('facilities.index'))->assertOk()
            ->assertSee('<span class="account-badge">', false)
            ->assertSeeTextInOrder(['Signed in as', 'Siti Student', 'Student account', 'Sign out'])
            ->assertDontSee('account-badge--staff');
    }

    public function test_staff_see_their_name_and_a_staff_badge_in_the_header(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff', 'is_facility_staff' => true]));

        $this->get(route('bookings.index'))->assertOk()
            ->assertSee('<span class="account-badge account-badge--staff">', false)
            ->assertSeeTextInOrder(['Signed in as', 'Sam Staff', 'Staff account', 'Sign out'])
            ->assertDontSeeText('Student account');
    }

    public function test_visitors_who_are_not_signed_in_see_no_badge(): void
    {
        $this->get(route('facilities.index'))->assertOk()
            ->assertSeeText('Sign in')
            ->assertDontSee('account-badge')
            ->assertDontSeeText('Signed in as');
    }
}
