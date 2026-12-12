<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Console\Commands;

use App\Services\Attendance\CheckedOutBookingSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:sync-checked-out')]
#[Description('Complete checked-out bookings that the Booking module has not completed yet')]
class SyncCheckedOutBookings extends Command
{
    public function handle(CheckedOutBookingSync $sync): int
    {
        $results = $sync->run();
        $this->info("Checked-out bookings completed: {$results['completed']}.");
        if ($results['failed'] > 0) {
            $this->error("Bookings to retry: {$results['failed']}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
