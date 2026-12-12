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
use App\Models\UnavailablePeriod;
use App\Models\User;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;

final class BookingTimeline
{
    private const SLOT_MINUTES = 30;

    /**
     * @return array{
     *     message: ?string,
     *     slots: list<array{start: string, end: string, status: string, end_times: list<string>}>,
     *     closures: list<array{start: string, end: string, reason: string}>
     * }
     */
    public function forDate(User $user, Facility $facility, CarbonImmutable $date): array
    {
        $timezone = FacilityAvailabilityFacade::TIMEZONE;
        $date = $date->setTimezone($timezone)->startOfDay();
        $now = CarbonImmutable::now($timezone);
        $policy = BookingPolicy::query()->where('facility_category_id', $facility->facility_category_id)->first() ?? new BookingPolicy;

        if ($date->lt($now->startOfDay())) {
            return ['message' => 'Choose today or a future date.', 'slots' => [], 'closures' => []];
        }
        if ($date->gt($now->startOfDay()->addDays($policy->max_advance_days))) {
            return ['message' => "Choose a date no more than {$policy->max_advance_days} days in advance.", 'slots' => [], 'closures' => []];
        }

        $closedRanges = $this->closedRanges($facility, $date);
        $closures = array_map(fn (array $range): array => [
            'start' => $this->formatMinute($range['start']),
            'end' => $this->formatMinute($range['end']),
            'reason' => $range['reason'],
        ], $closedRanges);
        $windows = $this->openingWindows($facility, $date);
        if ($windows === []) {
            return ['message' => 'This facility has no opening hours on the selected day.', 'slots' => [], 'closures' => $closures];
        }

        $nextDay = $date->addDay();
        $facilityBookings = $facility->bookings()->where('status', BookingStatus::Confirmed)
            ->where('starts_at', '<', $nextDay)->where('ends_at', '>', $date)->get(['starts_at', 'ends_at']);
        $activeBookings = $user->bookings()->where('status', BookingStatus::Confirmed)->where('ends_at', '>', $now);
        $otherBookings = (clone $activeBookings)->where('facility_id', '!=', $facility->id)
            ->where('starts_at', '<', $nextDay)->where('ends_at', '>', $date)->get(['starts_at', 'ends_at']);

        $limitReached = $activeBookings->whereBelongsTo($policy, 'policy')->count() >= $policy->max_active_bookings;
        $canBook = ! $limitReached && $policy->max_duration_minutes > 0;
        $pastMinute = $date->isSameDay($now) ? $this->minuteOfDay($now) : -1;
        $step = $canBook ? min(self::SLOT_MINUTES, $policy->max_duration_minutes) : self::SLOT_MINUTES;
        $blocks = array_merge(
            $this->blockedRanges($facilityBookings, $date, 'booked'),
            $closedRanges,
            $this->blockedRanges($otherBookings, $date, 'unavailable'),
        );

        $slots = [];
        foreach ($windows as $window) {
            $edges = $this->slotEdges($window, $blocks, $step);
            for ($index = 1; $index < count($edges); $index++) {
                $start = $edges[$index - 1];
                $end = $edges[$index];
                $status = $this->blockingStatus($blocks, $start, $end);
                $suggestedStatus = $start <= $pastMinute ? 'past' : ($canBook ? 'available' : 'unavailable');
                $slots[] = ['start' => $start, 'end' => $end, 'status' => $status ?? $suggestedStatus];
            }
        }

        $message = match (true) {
            $limitReached => "You can have up to {$policy->max_active_bookings} active bookings in this facility category.",
            ! $canBook => 'Bookings are unavailable for this facility category.',
            ! in_array('available', array_column($slots, 'status'), true) => 'No times are available on the selected day.',
            default => null,
        };

        return [
            'message' => $message,
            'slots' => $this->formatSlots($slots, $policy->max_duration_minutes),
            'closures' => $closures,
        ];
    }

    /** @return list<array{start: int, end: int}> */
    private function openingWindows(Facility $facility, CarbonImmutable $date): array
    {
        $schedules = $facility->openingSchedules()->where('day_of_week', $date->dayOfWeekIso)
            ->orderBy('opens_at')->get(['opens_at', 'closes_at']);
        $windows = [];

        foreach ($schedules as $schedule) {
            $opens = $date->setTimeFromTimeString($schedule->opens_at);
            $closes = $date->setTimeFromTimeString($schedule->closes_at);
            $start = $this->minuteOfDay($opens) + ($opens->second > 0 ? 1 : 0);
            $end = $this->minuteOfDay($closes);
            if ($end <= $start) {
                continue;
            }

            $previous = array_key_last($windows);
            if ($previous !== null && $windows[$previous]['end'] >= $start) {
                $windows[$previous]['end'] = max($windows[$previous]['end'], $end);
            } else {
                $windows[] = ['start' => $start, 'end' => $end];
            }
        }

        return $windows;
    }

    /** @return list<array{start: int, end: int, status: string, reason: string}> */
    private function closedRanges(Facility $facility, CarbonImmutable $date): array
    {
        $records = $facility->unavailablePeriods()
            ->where('starts_at', '<', $date->addDay())->where('ends_at', '>', $date)
            ->orderBy('starts_at')->orderBy('ends_at')->orderBy('id')
            ->get(['starts_at', 'ends_at', 'reason']);
        $ranges = [];

        foreach ($records as $record) {
            $range = $this->rangeForDate($record, $date);
            if ($range !== null) {
                $ranges[] = $range + ['status' => 'closed', 'reason' => $record->reason];
            }
        }

        return $ranges;
    }

    /**
     * @param  iterable<Booking>  $records
     * @return list<array{start: int, end: int, status: string}>
     */
    private function blockedRanges(iterable $records, CarbonImmutable $date, string $status): array
    {
        $ranges = [];
        foreach ($records as $record) {
            $range = $this->rangeForDate($record, $date);
            if ($range !== null) {
                $ranges[] = $range + ['status' => $status];
            }
        }

        return $ranges;
    }

    /** @return array{start: int, end: int}|null */
    private function rangeForDate(Booking|UnavailablePeriod $record, CarbonImmutable $date): ?array
    {
        $start = $record->starts_at->setTimezone($date->timezone);
        $end = $record->ends_at->setTimezone($date->timezone);
        $startMinute = $start <= $date ? 0 : $this->minuteOfDay($start);
        $endMinute = $end >= $date->addDay() ? 1440 : $this->minuteOfDay($end) + ($end->second > 0 ? 1 : 0);

        return $startMinute < $endMinute ? ['start' => $startMinute, 'end' => $endMinute] : null;
    }

    /**
     * @param  array{start: int, end: int}  $window
     * @param  list<array{start: int, end: int, status: string}>  $blocks
     * @return list<int>
     */
    private function slotEdges(array $window, array $blocks, int $step): array
    {
        $edges = [$window['start'], $window['end']];
        for ($minute = $window['start'] + $step; $minute < $window['end']; $minute += $step) {
            $edges[] = $minute;
        }

        foreach ($blocks as $block) {
            if ($block['start'] < $window['end'] && $block['end'] > $window['start']) {
                $edges[] = max($window['start'], $block['start']);
                $edges[] = min($window['end'], $block['end']);
            }
        }

        $edges = array_unique($edges);
        sort($edges, SORT_NUMERIC);

        return $edges;
    }

    /** @param list<array{start: int, end: int, status: string}> $blocks */
    private function blockingStatus(array $blocks, int $start, int $end): ?string
    {
        foreach ($blocks as $block) {
            if ($block['start'] < $end && $block['end'] > $start) {
                return $block['status'];
            }
        }

        return null;
    }

    /**
     * @param  list<array{start: int, end: int, status: string}>  $slots
     * @return list<array{start: string, end: string, status: string, end_times: list<string>}>
     */
    private function formatSlots(array $slots, int $maximumDuration): array
    {
        $result = [];
        foreach ($slots as $index => $slot) {
            $endTimes = [];
            $latestEnd = $slot['start'] + $maximumDuration;
            $end = $slot['start'];

            for ($next = $index; isset($slots[$next]) && $slots[$next]['status'] === 'available'
                && $slots[$next]['start'] === $end && $end < $latestEnd; $next++) {
                $end = min($slots[$next]['end'], $latestEnd);
                $endTimes[] = $this->formatMinute($end);
            }

            $result[] = [
                'start' => $this->formatMinute($slot['start']),
                'end' => $this->formatMinute($slot['end']),
                'status' => $slot['status'],
                'end_times' => $endTimes,
            ];
        }

        return $result;
    }

    private function minuteOfDay(CarbonImmutable $time): int
    {
        return $time->hour * 60 + $time->minute;
    }

    private function formatMinute(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
