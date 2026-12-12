<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Console\Commands;

use App\Console\Concerns\CreatesFacilityAccount;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('facility:student {name : Student name} {email : Sign-in email address}')]
#[Description('Create a student account that can book facilities, for local development')]
class CreateFacilityStudent extends Command
{
    use CreatesFacilityAccount;

    public function handle(): int
    {
        return $this->createAccount(isStaff: false);
    }
}
