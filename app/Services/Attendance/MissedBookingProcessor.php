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
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class MissedBookingProcessor
{
    public function __construct(private BookingStatusClient $bookingClient, private AttendanceDemoMode $demoMode) {}

    /** @return array{recorded: int, failed: int} */
    public function run(): array
    {
        $now = CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE);
        $results = ['recorded' => 0, 'failed' => 0];

        Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::NoShow])
            ->where('starts_at', '<=', $now)
            ->whereDoesntHave('attendanceRecord')
            ->whereDoesntHave('attendanceRecords', fn (Builder $query) => $query->onlyTrashed()->where('status', AttendanceStatus::NoShow))
            ->with('policy')
            ->chunkById(100, function (Collection $bookings) use ($now, &$results): void {
                foreach ($bookings as $booking) {
                    if ($booking->status === BookingStatus::Confirmed && $this->demoMode->checkInDeadline($booking)->gt($now)) {
                        continue;
                    }

                    try {
                        if ($this->bookingClient->recordNoShow($booking)) {
                            $results['recorded']++;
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
