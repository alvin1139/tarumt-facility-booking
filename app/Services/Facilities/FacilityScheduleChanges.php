<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Services\Facilities;

use App\Models\Facility;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityScheduleChanges
{
    private const CONFLICT_PREVIEW_LIMIT = 3;

    public function __construct(
        private BookingAvailabilityClient $bookings,
        private FacilityAvailabilityFacade $availability,
    ) {}

    /**
     * Adds a temporary closure. For an emergency closure, the Booking module first cancels the confirmed
     * bookings that overlap it, and their members see the closure reason on their booking.
     *
     * The cancellation is a separate web service call made before this module's transaction starts:
     * a write in another module cannot be rolled back with this transaction, and the facility is not
     * kept locked while waiting for it. Cancelling again skips bookings that are already cancelled,
     * so if the closure is not saved, staff can simply submit it again.
     *
     * @param  array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, reason: string}  $period
     * @return int The number of bookings cancelled.
     */
    public function addClosure(Facility $facility, array $period, bool $cancelAffectedBookings): int
    {
        $cancelled = $cancelAffectedBookings
            ? $this->bookings->cancelForClosure($facility, $period['starts_at'], $period['ends_at'], $period['reason'])
            : 0;

        $this->apply($facility, fn (Facility $lockedFacility) => $lockedFacility->unavailablePeriods()->create($period));

        return $cancelled;
    }

    /** @param  Closure(Facility): mixed  $change */
    public function apply(Facility $facility, Closure $change): void
    {
        DB::transaction(function () use ($facility, $change): void {
            $lockedFacility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $bookedSlots = $this->bookings->confirmedSlots($lockedFacility);

            $change($lockedFacility);

            $conflicts = [];
            foreach ($bookedSlots as $slot) {
                $result = $this->availability->check($lockedFacility, $slot['start'], $slot['end']);
                if (! $result['available']) {
                    $conflicts[] = $slot;
                    if (count($conflicts) > self::CONFLICT_PREVIEW_LIMIT) {
                        break;
                    }
                }
            }

            if ($conflicts !== []) {
                throw ValidationException::withMessages([
                    'schedule' => 'This change would block confirmed bookings. '.$this->describeConflicts($conflicts),
                ]);
            }
        });
    }

    public function removeFacility(Facility $facility): void
    {
        DB::transaction(function () use ($facility): void {
            $lockedFacility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $bookedSlots = $this->bookings->confirmedSlots($lockedFacility);

            if ($bookedSlots !== []) {
                throw ValidationException::withMessages([
                    'facility' => 'This facility still has confirmed bookings. '.$this->describeConflicts($bookedSlots),
                ]);
            }

            $lockedFacility->delete();
        });
    }

    /** @param list<array{start: CarbonImmutable, end: CarbonImmutable}> $slots */
    private function describeConflicts(array $slots): string
    {
        $times = [];
        foreach (array_slice($slots, 0, self::CONFLICT_PREVIEW_LIMIT) as $slot) {
            $start = $slot['start']->setTimezone(FacilityAvailabilityFacade::TIMEZONE);
            $end = $slot['end']->setTimezone(FacilityAvailabilityFacade::TIMEZONE);
            $endFormat = $start->isSameDay($end) ? 'H:i' : 'j M Y H:i';
            $times[] = $start->format('j M Y H:i').'–'.$end->format($endFormat);
        }

        $message = 'Affected booking times (MYT) include '.implode(', ', $times).'.';
        if (count($slots) > self::CONFLICT_PREVIEW_LIMIT) {
            $message .= ' More bookings are affected.';
        }

        return $message;
    }
}
