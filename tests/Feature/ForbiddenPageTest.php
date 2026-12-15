<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForbiddenPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_who_opens_a_staff_page_is_told_which_account_is_signed_in(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Siti Student']));

        $this->get(route('reports.index'))
            ->assertForbidden()
            ->assertSeeText('Facility staff only')
            ->assertSeeTextInOrder(['Signed in as', 'Siti Student', 'Student account'])
            ->assertSeeText('Sign out, then sign in with a facility staff account to continue.')
            ->assertSee('<a class="button" href="'.route('facilities.index').'">Back to facilities</a>', false)
            ->assertSee('<button class="button button--secondary" type="submit">Sign out</button>', false);
    }

    public function test_a_signed_out_visitor_is_asked_to_sign_in_with_a_staff_account(): void
    {
        $this->withViewErrors([])
            ->view('errors.403')
            ->assertSeeText('Facility staff only')
            ->assertSeeText('Sign in with a facility staff account to continue.')
            ->assertSee('<a class="button" href="'.route('login').'">Sign in</a>', false)
            ->assertDontSeeText('Signed in as');
    }

    public function test_staff_who_are_refused_are_not_told_to_use_a_staff_account(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff', 'is_facility_staff' => true]));

        $this->withViewErrors([])
            ->view('errors.403')
            ->assertSeeText('Access denied')
            ->assertSeeTextInOrder(['Signed in as', 'Sam Staff', 'Facility staff account'])
            ->assertDontSeeText('Facility staff only')
            ->assertDontSeeText('with a facility staff account to continue');
    }
}
