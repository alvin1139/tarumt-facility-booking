<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Console\Concerns;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates a sign-in account from the console. There is no public registration page,
 * so staff and student accounts are created by whoever runs the system locally.
 *
 * @mixin Command
 */
trait CreatesFacilityAccount
{
    protected function createAccount(bool $isStaff): int
    {
        $kind = $isStaff ? 'Staff' : 'Student';
        if (! $this->getLaravel()->environment('local')) {
            $this->error('This command is only available in the local environment.');

            return self::FAILURE;
        }

        $name = trim((string) $this->argument('name'));
        $email = Str::lower(trim((string) $this->argument('email')));

        $identity = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255']],
        );

        if ($identity->fails()) {
            $this->error($identity->errors()->first());

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('This email address already belongs to an account. Use a different address.');

            return self::FAILURE;
        }

        $password = $this->secret('New password (at least 12 characters)', false);

        if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Use at least 12 characters and no more than 72 bytes.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Confirm password', false)) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        $user = new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = $password;
        $user->is_facility_staff = $isStaff;

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $this->error('This email address already belongs to an account. Use a different address.');

            return self::FAILURE;
        }

        $this->info("{$kind} account created. Sign in using {$email}.");

        return self::SUCCESS;
    }
}
