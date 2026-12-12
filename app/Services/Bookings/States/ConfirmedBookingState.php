<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings\States;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class ConfirmedBookingState extends BookingState
{
    public function canCancel(Booking $booking, CarbonImmutable $now): bool
    {
        return $now->lessThan($booking->starts_at);
    }

    public function cancel(Booking $booking, CarbonImmutable $now): void
    {
        if (! $this->canCancel($booking, $now)) {
            throw ValidationException::withMessages(['booking' => 'This booking has already started.']);
        }

        $booking->status = BookingStatus::Cancelled;
        $booking->cancelled_at = $now;
        $booking->save();
    }

    public function markNoShow(Booking $booking, CarbonImmutable $now): void
    {
        if ($now->lessThan($booking->checkInDeadline())) {
            throw ValidationException::withMessages(['booking' => 'The check-in grace period is still open.']);
        }

        $booking->status = BookingStatus::NoShow;
        $booking->no_show_at = $now;
        $booking->save();
    }

    /** Facility staff closed the facility in an emergency. The member sees the reason on the booking. */
    public function cancelForClosure(Booking $booking, CarbonImmutable $now, string $reason): void
    {
        if (! $this->canCancel($booking, $now)) {
            $endsAt = $booking->ends_at->setTimezone(FacilityAvailabilityFacade::TIMEZONE)->format('H:i');
            throw ValidationException::withMessages([
                'booking' => "Booking {$booking->booking_code} has already started, so it cannot be cancelled. Check it out first, or start the closure after it ends at {$endsAt}.",
            ]);
        }

        $booking->status = BookingStatus::Cancelled;
        $booking->cancelled_at = $now;
        $booking->cancellation_reason = $reason;
        $booking->save();
    }

    /** Called after check-out. The booking stops holding the facility, so any remaining time can be booked again. */
    public function complete(Booking $booking, CarbonImmutable $now): void
    {
        if ($now->lessThan($booking->starts_at)) {
            throw ValidationException::withMessages(['booking' => 'A booking cannot be completed before it starts.']);
        }

        $booking->status = BookingStatus::Completed;
        $booking->completed_at = $now;
        $booking->save();
    }
}
