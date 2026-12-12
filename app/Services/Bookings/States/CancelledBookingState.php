<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings\States;

use App\Models\Booking;

final class CancelledBookingState extends BookingState
{
    public function canRemove(): bool
    {
        return true;
    }

    public function remove(Booking $booking): void
    {
        $booking->delete();
    }
}
