<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Facility;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;

final class ConfirmedBookingSlots
{
    /** @return list<array{start: CarbonImmutable, end: CarbonImmutable}> */
    public function forFacility(Facility $facility): array
    {
        return $facility->bookings()
            ->where('status', BookingStatus::Confirmed)
            ->where('ends_at', '>', CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE))
            ->orderBy('starts_at')
            ->get(['starts_at', 'ends_at'])
            ->map(fn (Booking $booking): array => ['start' => $booking->starts_at, 'end' => $booking->ends_at])
            ->all();
    }
}
