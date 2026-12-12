<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Services\Facilities;

use App\Models\Facility;
use Carbon\CarbonImmutable;

class OpeningHoursCheck
{
    /**
     * Check whether the day's windows continuously cover the requested time.
     */
    public function covers(Facility $facility, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $coveredUntil = $start;
        $schedules = $facility->openingSchedules()
            ->where('day_of_week', $start->dayOfWeekIso)
            ->orderBy('opens_at')
            ->get();

        foreach ($schedules as $schedule) {
            $opensAt = $start->setTimeFromTimeString($schedule->opens_at);
            $closesAt = $start->setTimeFromTimeString($schedule->closes_at);

            if ($opensAt->greaterThan($coveredUntil)) {
                return false;
            }

            if ($closesAt->greaterThan($coveredUntil)) {
                $coveredUntil = $closesAt;
            }

            if ($coveredUntil->greaterThanOrEqualTo($end)) {
                return true;
            }
        }

        return false;
    }
}
