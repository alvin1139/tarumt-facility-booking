<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Observers;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Services\Attendance\BookingStatusClient;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Observer pattern: the second observer of an attendance record, next to the audit trail observer.
 * When a record changes to checked out, it tells the Booking module through its web service that the
 * booking is completed, which releases the remaining booked time. It runs only after the check-out has
 * been saved, so a failed call never undoes the check-out; attendance:sync-checked-out retries it.
 */
final class BookingCompletionObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private BookingStatusClient $bookings) {}

    public function updated(AttendanceRecord $attendanceRecord): void
    {
        if ($attendanceRecord->status !== AttendanceStatus::CheckedOut || ! $attendanceRecord->wasChanged('status')) {
            return;
        }

        try {
            $this->bookings->complete($attendanceRecord->booking);
        } catch (RuntimeException|ValidationException $exception) {
            report($exception);
        }
    }
}
