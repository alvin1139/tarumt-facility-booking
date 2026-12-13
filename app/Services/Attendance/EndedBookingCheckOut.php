<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Checks out members who were still checked in when their booking ended, so a check-out that staff
 * forgot does not keep the booking open. The check-out then completes the booking in the usual way
 * (see BookingCompletionObserver). A record that staff archive while this runs is skipped.
 */
final class EndedBookingCheckOut
{
    public function __construct(private AttendanceService $attendance) {}

    /** @return array{checked_out: int} */
    public function run(): array
    {
        $now = CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE);
        $results = ['checked_out' => 0];

        Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->where('ends_at', '<=', $now)
            ->whereHas('attendanceRecord', fn (Builder $query) => $query->where('status', AttendanceStatus::CheckedIn))
            ->with('attendanceRecord')
            ->chunkById(100, function (Collection $bookings) use (&$results): void {
                foreach ($bookings as $booking) {
                    try {
                        if ($booking->attendanceRecord !== null
                            && $this->attendance->checkOutEndedBooking($booking->attendanceRecord)) {
                            $results['checked_out']++;
                        }
                    } catch (ModelNotFoundException) {
                        continue;
                    }
                }
            });

        return $results;
    }
}
