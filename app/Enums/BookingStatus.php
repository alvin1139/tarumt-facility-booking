<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Enums;

enum BookingStatus: string
{
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
            self::Completed => 'Completed',
        };
    }
}
