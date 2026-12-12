<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Completes checked-out bookings that the Booking module could not be told about at check-out time. */
final class CheckedOutBookingSync
{
    public function __construct(private BookingStatusClient $bookingClient) {}

    /** @return array{completed: int, failed: int} */
    public function run(): array
    {
        $results = ['completed' => 0, 'failed' => 0];

        Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->whereHas('attendanceRecord', fn (Builder $query) => $query->where('status', AttendanceStatus::CheckedOut))
            ->chunkById(100, function (Collection $bookings) use (&$results): void {
                foreach ($bookings as $booking) {
                    try {
                        if ($this->bookingClient->complete($booking)) {
                            $results['completed']++;
                        }
                    } catch (ValidationException) {
                        continue;
                    } catch (RuntimeException $exception) {
                        report($exception);
                        $results['failed']++;
                    }
                }
            });

        return $results;
    }
}
