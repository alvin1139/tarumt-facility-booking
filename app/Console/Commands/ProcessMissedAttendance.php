<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Console\Commands;

use App\Services\Attendance\MissedBookingProcessor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attendance:process-missed')]
#[Description('Record missed bookings after the check-in deadline')]
class ProcessMissedAttendance extends Command
{
    public function handle(MissedBookingProcessor $processor): int
    {
        $results = $processor->run();
        $this->info("Missed bookings recorded: {$results['recorded']}.");
        if ($results['failed'] > 0) {
            $this->error("Bookings to retry: {$results['failed']}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
