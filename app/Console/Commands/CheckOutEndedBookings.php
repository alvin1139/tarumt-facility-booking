<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Console\Commands;

use App\Services\Attendance\EndedBookingCheckOut;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:check-out-ended')]
#[Description('Check out members who were still checked in when their booking ended')]
class CheckOutEndedBookings extends Command
{
    public function handle(EndedBookingCheckOut $checkOut): int
    {
        $results = $checkOut->run();
        $this->info("Bookings checked out automatically: {$results['checked_out']}.");

        return self::SUCCESS;
    }
}
