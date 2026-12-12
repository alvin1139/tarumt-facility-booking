<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountCommandsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, bool, string}> */
    public static function accountKinds(): array
    {
        return [
            'staff account' => ['facility:staff', true, 'Staff account created.'],
            'student account' => ['facility:student', false, 'Student account created.'],
        ];
    }

    #[DataProvider('accountKinds')]
    public function test_command_creates_an_account_that_can_sign_in(string $command, bool $isStaff, string $message): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->artisan($command, ['name' => 'Demo Account', 'email' => ' Demo@Example.TEST '])
            ->expectsQuestion('New password (at least 12 characters)', 'a-long-demo-password')
            ->expectsQuestion('Confirm password', 'a-long-demo-password')
            ->expectsOutputToContain($message)
            ->assertSuccessful();

        $user = User::query()->where('email', 'demo@example.test')->sole();
        $this->assertSame($isStaff, $user->is_facility_staff);
        $this->assertTrue(Hash::check('a-long-demo-password', $user->password));

        $this->app->detectEnvironment(fn (): string => 'testing');
        $this->post(route('facility.login.store'), ['email' => 'demo@example.test', 'password' => 'a-long-demo-password'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_command_rejects_short_passwords_duplicates_and_non_local_environments(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        User::factory()->create(['email' => 'taken@example.test']);

        $this->artisan('facility:student', ['name' => 'Short', 'email' => 'short@example.test'])
            ->expectsQuestion('New password (at least 12 characters)', 'too-short')
            ->assertFailed();
        $this->artisan('facility:student', ['name' => 'Taken', 'email' => 'taken@example.test'])
            ->expectsOutputToContain('already belongs to an account')
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'short@example.test']);

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->artisan('facility:staff', ['name' => 'Remote', 'email' => 'remote@example.test'])
            ->expectsOutputToContain('only available in the local environment')
            ->assertFailed();
    }
}
