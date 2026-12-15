<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingPolicy;
use App\Models\Facility;
use App\Models\User;
use App\Services\Bookings\States\BookingState;
use App\Services\Bookings\States\CancelledBookingState;
use App\Services\Bookings\States\CompletedBookingState;
use App\Services\Bookings\States\ConfirmedBookingState;
use App\Services\Bookings\States\NoShowBookingState;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BookingService
{
    private const MAX_CODE_ATTEMPTS = 30;

    public function __construct(
        private FacilityOperatingTimeClient $facilityTimes,
        private BookingCodeGenerator $codes,
    ) {}

    public function create(User $user, Facility $facility, CarbonImmutable $start, CarbonImmutable $end): Booking
    {
        return $this->book($user, $facility, $start, $end, startsNow: false);
    }

    /**
     * Demo mode only (config app.demo_mode): books the facility from the current minute, so staff can check the
     * booking in at once during a presentation. Every other booking rule still applies.
     */
    public function createStartingNow(User $user, Facility $facility, int $minutes): Booking
    {
        if (config('app.demo_mode') !== true) {
            throw ValidationException::withMessages(['start_time' => 'Bookings that start now are only available in demo mode.']);
        }

        $start = CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE)->startOfMinute();

        return $this->book($user, $facility, $start, $start->addMinutes($minutes), startsNow: true);
    }

    /** @param  bool  $startsNow  True only for a demo booking, which may start at the current minute. */
    private function book(User $user, Facility $facility, CarbonImmutable $start, CarbonImmutable $end, bool $startsNow): Booking
    {
        $start = $start->setTimezone(FacilityAvailabilityFacade::TIMEZONE);
        $end = $end->setTimezone(FacilityAvailabilityFacade::TIMEZONE);

        return DB::transaction(function () use ($user, $facility, $start, $end, $startsNow): Booking {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $lockedFacility = Facility::query()->lockForUpdate()->find($facility->getKey());
            if ($lockedFacility === null) {
                throw ValidationException::withMessages(['facility_id' => 'This facility is no longer available.']);
            }

            $now = CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE);
            if (! $startsNow && $start <= $now) {
                throw ValidationException::withMessages(['start_time' => 'Choose a start time in the future.']);
            }

            if ($end <= $start || ! $start->isSameDay($end)) {
                throw ValidationException::withMessages(['end_time' => 'Choose a later end time on the same date.']);
            }

            $policy = BookingPolicy::query()->lockForUpdate()->firstOrCreate(
                ['facility_category_id' => $lockedFacility->facility_category_id],
                BookingPolicy::DEFAULT_RULES,
            );

            if ($start->greaterThan($now->addDays($policy->max_advance_days)->endOfDay())) {
                throw ValidationException::withMessages([
                    'date' => "Choose a date no more than {$policy->max_advance_days} days in advance.",
                ]);
            }

            if ($end->greaterThan($start->addMinutes($policy->max_duration_minutes))) {
                throw ValidationException::withMessages([
                    'end_time' => "Bookings for this category can last up to {$policy->max_duration_minutes} minutes.",
                ]);
            }

            $activeBookings = $lockedUser->bookings()
                ->where('status', BookingStatus::Confirmed)
                ->where('ends_at', '>', $now);

            if ((clone $activeBookings)->whereBelongsTo($policy, 'policy')->count() >= $policy->max_active_bookings) {
                throw ValidationException::withMessages([
                    'facility_id' => "You can have up to {$policy->max_active_bookings} active bookings in this facility category.",
                ]);
            }

            if ((clone $activeBookings)->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['start_time' => 'You already have a booking during this time.']);
            }

            if ($lockedFacility->bookings()->where('status', BookingStatus::Confirmed)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw ValidationException::withMessages(['start_time' => 'This facility is already booked during part of that time.']);
            }

            $availability = $this->facilityTimes->check($lockedFacility, $start, $end);
            if (! $availability['available']) {
                throw ValidationException::withMessages(['start_time' => $availability['message']]);
            }

            $booking = new Booking;
            $booking->user()->associate($lockedUser);
            $booking->facility()->associate($lockedFacility);
            $booking->policy()->associate($policy);
            $booking->starts_at = $start;
            $booking->ends_at = $end;
            $booking->status = BookingStatus::Confirmed;
            $this->saveWithCode($booking, $startsNow);

            return $booking;
        }, 3);
    }

    private function saveWithCode(Booking $booking, bool $startsNow): void
    {
        for ($attempt = 0; $attempt < self::MAX_CODE_ATTEMPTS; $attempt++) {
            if (! $startsNow && $booking->starts_at <= CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE)) {
                throw ValidationException::withMessages(['start_time' => 'Choose a start time in the future.']);
            }

            $booking->reference = 'BK-'.Str::ulid();
            $booking->booking_code = $this->codes->generate();
            try {
                $booking->save();

                return;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw ValidationException::withMessages(['date' => 'Could not assign a unique booking code for this date. Please try again.']);
    }

    public function canCancel(Booking $booking): bool
    {
        return $this->state($booking)->canCancel($booking, CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE));
    }

    public function canRemove(Booking $booking): bool
    {
        return $this->state($booking)->canRemove();
    }

    public function cancel(Booking $booking, User $user): void
    {
        DB::transaction(function () use ($booking, $user): void {
            $lockedBooking = $this->lockOwnedBooking($booking, $user);
            $this->state($lockedBooking)->cancel($lockedBooking, CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE));
        }, 3);
    }

    public function remove(Booking $booking, User $user): void
    {
        DB::transaction(function () use ($booking, $user): void {
            $lockedBooking = $this->lockOwnedBooking($booking, $user);
            $this->state($lockedBooking)->remove($lockedBooking);
        }, 3);
    }

    public function markNoShow(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->getKey());
            $this->state($lockedBooking)->markNoShow($lockedBooking, CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE));
        }, 3);
    }

    /**
     * Cancels every confirmed, unfinished booking of the facility that overlaps a closure.
     * Either all of them are cancelled or, if one has already started, none are.
     *
     * @return Collection<int, Booking>
     */
    public function cancelForClosure(Facility $facility, CarbonImmutable $start, CarbonImmutable $end, string $reason): Collection
    {
        return DB::transaction(function () use ($facility, $start, $end, $reason): Collection {
            $now = CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE);
            $bookings = Booking::query()
                ->whereBelongsTo($facility)
                ->where('status', BookingStatus::Confirmed)
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->where('ends_at', '>', $now)
                ->orderBy('starts_at')
                ->lockForUpdate()
                ->get();

            foreach ($bookings as $booking) {
                $this->state($booking)->cancelForClosure($booking, $now, $reason);
            }

            return $bookings;
        }, 3);
    }

    /** @return bool True when this call completed the booking, false when it was already completed. */
    public function complete(Booking $booking): bool
    {
        return DB::transaction(function () use ($booking): bool {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->getKey());
            $wasCompleted = $lockedBooking->status === BookingStatus::Completed;
            $this->state($lockedBooking)->complete($lockedBooking, CarbonImmutable::now(FacilityAvailabilityFacade::TIMEZONE));

            return ! $wasCompleted;
        }, 3);
    }

    private function lockOwnedBooking(Booking $booking, User $user): Booking
    {
        return $user->bookings()->lockForUpdate()->findOrFail($booking->getKey());
    }

    private function state(Booking $booking): BookingState
    {
        return match ($booking->status) {
            BookingStatus::Confirmed => new ConfirmedBookingState,
            BookingStatus::Cancelled => new CancelledBookingState,
            BookingStatus::NoShow => new NoShowBookingState,
            BookingStatus::Completed => new CompletedBookingState,
        };
    }
}
