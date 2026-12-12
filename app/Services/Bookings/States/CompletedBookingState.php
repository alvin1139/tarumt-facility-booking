<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings\States;

use App\Models\Booking;
use Carbon\CarbonImmutable;

/** A booking that was used and checked out. It can no longer be cancelled, removed or marked as a no-show. */
final class CompletedBookingState extends BookingState
{
    public function complete(Booking $booking, CarbonImmutable $now): void
    {
        // Attendance retries keep the original completion time.
    }
}
