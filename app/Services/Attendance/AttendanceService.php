<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AttendanceService
{
    public function __construct(private BookingService $bookingService, private AttendanceDemoMode $demoMode) {}

    public function checkIn(string $reference, User $staff): AttendanceRecord
    {
        Gate::forUser($staff)->authorize('manage-attendance');

        return DB::transaction(function () use ($reference, $staff): AttendanceRecord {
            $booking = Booking::query()
                ->where('booking_date', $this->now()->toDateString())
                ->where('booking_code', $reference)
                ->lockForUpdate()->first();
            if ($booking === null) {
                throw ValidationException::withMessages(['reference' => 'No booking for today matches this code.']);
            }

            if ($booking->status !== BookingStatus::Confirmed) {
                throw ValidationException::withMessages(['reference' => 'Only a confirmed booking can be checked in.']);
            }
            if ($booking->attendanceRecords()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'reference' => 'This booking already has an attendance record. Review its active or archived record.',
                ]);
            }

            $now = $this->now();
            if (! $this->isWithinCheckInWindow($booking, $now)) {
                throw ValidationException::withMessages([
                    'reference' => 'Check-in must be between the start of the booking and the end of the check-in period.',
                ]);
            }

            $record = new AttendanceRecord;
            $record->booking()->associate($booking);
            $record->checkedInBy()->associate($staff);
            $record->status = AttendanceStatus::CheckedIn;
            $record->checked_in_at = $now;
            $record->prepareAudit($staff, 'checked_in');
            $record->save();

            return $record;
        }, 3);
    }

    public function checkOut(AttendanceRecord $record, User $staff): void
    {
        Gate::forUser($staff)->authorize('manage-attendance');

        DB::transaction(function () use ($record, $staff): void {
            $locked = $this->lockRecord($record);
            if ($locked->status !== AttendanceStatus::CheckedIn || $locked->checked_in_at === null
                || $locked->checked_out_at !== null || $locked->booking->status !== BookingStatus::Confirmed) {
                throw ValidationException::withMessages(['attendance' => 'Only a current check-in can be checked out.']);
            }

            $now = $this->now();
            if ($now->lt($locked->checked_in_at)) {
                throw ValidationException::withMessages(['attendance' => 'Check-out cannot be earlier than check-in.']);
            }

            $locked->prepareAudit($staff, 'checked_out');
            $locked->checkedOutBy()->associate($staff);
            $locked->checked_out_at = $now;
            $locked->status = AttendanceStatus::CheckedOut;
            $locked->save();
        }, 3);
    }

    /**
     * Checks out a member who was still checked in when the booking ended. The check-out time is the end of
     * the booking, no staff member is recorded, and the change history shows that the system checked it out.
     *
     * @return bool True when this call checked the member out.
     */
    public function checkOutEndedBooking(AttendanceRecord $record): bool
    {
        return DB::transaction(function () use ($record): bool {
            $locked = $this->lockRecord($record);
            $booking = $locked->booking;
            if ($locked->status !== AttendanceStatus::CheckedIn || $locked->checked_in_at === null
                || $locked->checked_out_at !== null || $booking->status !== BookingStatus::Confirmed
                || $booking->ends_at->gt($this->now())) {
                return false;
            }

            $locked->prepareAudit(null, 'checked_out', 'Checked out automatically when the booking ended.');
            $locked->checkedOutBy()->dissociate();
            $locked->checked_out_at = $booking->ends_at->max($locked->checked_in_at);
            $locked->status = AttendanceStatus::CheckedOut;
            $locked->save();

            return true;
        }, 3);
    }

    public function correct(AttendanceRecord $record, CarbonImmutable $checkIn, ?CarbonImmutable $checkOut, string $reason, User $staff): void
    {
        Gate::forUser($staff)->authorize('manage-attendance');
        $reason = $this->validateReason($reason);

        DB::transaction(function () use ($record, $checkIn, $checkOut, $reason, $staff): void {
            $locked = $this->lockRecord($record);
            $bookingStatus = $locked->booking->status;
            if ($locked->status === AttendanceStatus::NoShow
                || ! in_array($bookingStatus, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
                throw ValidationException::withMessages(['attendance' => 'Only attended bookings can have their times corrected.']);
            }
            if ($bookingStatus === BookingStatus::Completed && $checkOut === null) {
                throw ValidationException::withMessages([
                    'checked_out_at' => 'This booking was completed at check-out and its remaining time was released. Correct the check-out time instead of removing it.',
                ]);
            }

            $now = $this->now();
            if ($checkIn->gt($now) || ! $this->isWithinCheckInWindow($locked->booking, $checkIn)) {
                throw ValidationException::withMessages([
                    'checked_in_at' => 'Enter a check-in time within the original check-in period and no later than now.',
                ]);
            }
            if ($checkOut !== null && ($checkOut->lt($checkIn) || $checkOut->gt($now))) {
                throw ValidationException::withMessages([
                    'checked_out_at' => 'Enter a check-out time between the check-in time and now.',
                ]);
            }

            $locked->prepareAudit($staff, 'corrected', $reason);
            $locked->checked_in_at = $checkIn->setTimezone(FacilityAvailabilityFacade::TIMEZONE);
            $locked->checked_out_at = $checkOut?->setTimezone(FacilityAvailabilityFacade::TIMEZONE);
            $locked->status = $checkOut === null ? AttendanceStatus::CheckedIn : AttendanceStatus::CheckedOut;
            if ($checkOut === null) {
                $locked->checkedOutBy()->dissociate();
            } elseif ($locked->checked_out_by_id === null) {
                $locked->checkedOutBy()->associate($staff);
            }

            if (! $locked->isDirty()) {
                throw ValidationException::withMessages(['attendance' => 'Change at least one time to save a correction.']);
            }

            $locked->save();
        }, 3);
    }

    public function delete(AttendanceRecord $record, string $reason, User $staff): void
    {
        Gate::forUser($staff)->authorize('manage-attendance');
        $reason = $this->validateReason($reason);

        DB::transaction(function () use ($record, $reason, $staff): void {
            $locked = $this->lockRecord($record);
            $locked->prepareAudit($staff, 'deleted', $reason);
            $locked->delete();
        }, 3);
    }

    public function restore(AttendanceRecord $record, string $reason, User $staff): void
    {
        Gate::forUser($staff)->authorize('manage-attendance');
        $reason = $this->validateReason($reason);

        DB::transaction(function () use ($record, $reason, $staff): void {
            $locked = $this->lockRecord($record, includeArchived: true);
            $blockedReason = $this->restoreBlockedReason($locked);
            if ($blockedReason !== null) {
                throw ValidationException::withMessages(['attendance' => $blockedReason]);
            }

            $locked->prepareAudit($staff, 'restored', $reason);
            $locked->restore();
        }, 3);
    }

    public function restoreBlockedReason(AttendanceRecord $record): ?string
    {
        if (! $record->trashed()) {
            return 'Only an archived attendance record can be restored.';
        }

        if ($record->booking->status === BookingStatus::NoShow && $record->status !== AttendanceStatus::NoShow) {
            return 'This booking has been marked No-show and its remaining time was released. The original record is kept in the archive.';
        }

        if ($record->booking->attendanceRecord()->exists()) {
            return 'This booking already has an active attendance record.';
        }

        return null;
    }

    public function recordMissed(Booking $booking): bool
    {
        return DB::transaction(function () use ($booking): bool {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $record = $lockedBooking->attendanceRecord()->lockForUpdate()->first();
            if ($record?->status === AttendanceStatus::NoShow && $lockedBooking->status === BookingStatus::NoShow) {
                return false;
            }
            if ($record !== null) {
                throw ValidationException::withMessages(['booking' => 'This booking already has an attendance record.']);
            }
            if ($lockedBooking->status === BookingStatus::NoShow
                && $lockedBooking->attendanceRecords()->onlyTrashed()->where('status', AttendanceStatus::NoShow)->exists()) {
                return false;
            }

            $this->bookingService->markNoShow($lockedBooking);
            $lockedBooking->refresh();
            if ($lockedBooking->no_show_at === null) {
                $lockedBooking->no_show_at = $this->now();
                $lockedBooking->save();
            }

            $missed = new AttendanceRecord;
            $missed->booking()->associate($lockedBooking);
            $missed->status = AttendanceStatus::NoShow;
            $missed->missed_at = $lockedBooking->no_show_at;
            $missed->save();

            return true;
        }, 3);
    }

    private function lockRecord(AttendanceRecord $record, bool $includeArchived = false): AttendanceRecord
    {
        $booking = Booking::withTrashed()->lockForUpdate()->findOrFail($record->booking_id);
        $query = $booking->attendanceRecords()->lockForUpdate();
        if ($includeArchived) {
            $query->withTrashed();
        }

        $locked = $query->findOrFail($record->id);
        $locked->setRelation('booking', $booking);

        return $locked;
    }

    private function isWithinCheckInWindow(Booking $booking, CarbonImmutable $time): bool
    {
        return $time->gte($booking->starts_at) && $time->lt($this->demoMode->checkInDeadline($booking));
    }

    private function validateReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'Enter a reason of up to 255 characters.']);
        }

        return $reason;
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE);
    }
}
