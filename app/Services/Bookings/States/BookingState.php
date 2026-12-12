<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings\States;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

abstract class BookingState
{
    public function canCancel(Booking $booking, CarbonImmutable $now): bool
    {
        return false;
    }

    public function canRemove(): bool
    {
        return false;
    }

    public function cancel(Booking $booking, CarbonImmutable $now): void
    {
        throw ValidationException::withMessages(['booking' => 'Only a confirmed booking can be cancelled before it starts.']);
    }

    public function remove(Booking $booking): void
    {
        throw ValidationException::withMessages(['booking' => 'Only cancelled bookings can be removed.']);
    }

    public function markNoShow(Booking $booking, CarbonImmutable $now): void
    {
        throw ValidationException::withMessages(['booking' => 'Only a confirmed booking can be marked as a no-show.']);
    }

    public function complete(Booking $booking, CarbonImmutable $now): void
    {
        throw ValidationException::withMessages(['booking' => 'Only a confirmed booking can be completed.']);
    }

    public function cancelForClosure(Booking $booking, CarbonImmutable $now, string $reason): void
    {
        throw ValidationException::withMessages(['booking' => 'Only a confirmed booking can be cancelled for a closure.']);
    }
}
