<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Services\Attendance;

use App\Models\AttendanceDemoSession;
use App\Models\Booking;
use App\Models\User;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Demo attendance mode, for presentations. Staff turn it on and off with a button on the Attendance page, which
 * shows only while DEMO_MODE (config app.demo_mode) is on. While it is on, a booking can be checked in at any time
 * until it ends, instead of only during its check-in grace period, and it becomes a no-show only when it ends.
 */
class AttendanceDemoMode
{
    /** Whether staff are offered the button at all: only while DEMO_MODE is on. */
    public function isAvailable(): bool
    {
        return config('app.demo_mode') === true;
    }

    /** The demo session that is on now, or null when demo attendance mode is off or DEMO_MODE is off. */
    public function current(): ?AttendanceDemoSession
    {
        if (! $this->isAvailable()) {
            return null;
        }

        return AttendanceDemoSession::query()->whereNull('ended_at')->latest('id')->first();
    }

    public function isOn(): bool
    {
        return $this->current() !== null;
    }

    /** Turns demo attendance mode on, or keeps the current session if it is already on. */
    public function start(User $staff): AttendanceDemoSession
    {
        Gate::forUser($staff)->authorize('manage-attendance');

        $session = $this->current();
        if ($session !== null) {
            return $session;
        }

        $session = new AttendanceDemoSession(['started_at' => CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE)]);
        $session->startedBy()->associate($staff);
        $session->save();

        return $session;
    }

    /** Turns demo attendance mode off, so the normal check-in grace period applies again. */
    public function end(User $staff): void
    {
        Gate::forUser($staff)->authorize('manage-attendance');

        AttendanceDemoSession::query()->whereNull('ended_at')->update([
            'ended_by_id' => $staff->id,
            'ended_at' => CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE),
        ]);
    }

    /**
     * The end of the booking's check-in period: the end of the booking while demo attendance mode is on, or else
     * the booking's own deadline (its check-in grace minutes after the start).
     */
    public function checkInDeadline(Booking $booking): CarbonImmutable
    {
        return $this->isOn() ? $booking->ends_at : $booking->checkInDeadline();
    }
}
