<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings\States;

use App\Models\Booking;
use Carbon\CarbonImmutable;

final class NoShowBookingState extends BookingState
{
    public function markNoShow(Booking $booking, CarbonImmutable $now): void
    {
        // Attendance retries keep the original no-show timestamp.
    }
}
