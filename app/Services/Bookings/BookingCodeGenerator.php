<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings;

class BookingCodeGenerator
{
    public function generate(): string
    {
        return sprintf('%06d', random_int(0, 999_999));
    }
}
