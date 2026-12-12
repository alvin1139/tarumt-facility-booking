<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Services\Facilities;

use App\Models\Facility;
use Carbon\CarbonImmutable;

class FacilityAvailabilityFacade
{
    public const TIMEZONE = 'Asia/Kuala_Lumpur';

    public function __construct(
        private readonly OpeningHoursCheck $openingHours,
        private readonly ClosureCheck $closures,
    ) {}

    /**
     * Check whether the facility is open throughout the requested period.
     *
     * @return array{available: bool, code: string, message: string}
     */
    public function check(Facility $facility, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $start = $start->setTimezone(self::TIMEZONE);
        $end = $end->setTimezone(self::TIMEZONE);

        if ($end->lessThanOrEqualTo($start) || ! $start->isSameDay($end)) {
            return $this->result(false, 'invalid_time_range', 'Enter a start time and a later end time on the same date.');
        }

        if ($facility->trashed()) {
            return $this->result(false, 'facility_deleted', 'This facility is no longer available.');
        }

        if (! $this->openingHours->covers($facility, $start, $end)) {
            return $this->result(false, 'outside_opening_hours', 'The requested period is outside the facility opening hours.');
        }

        if ($this->closures->overlaps($facility, $start, $end)) {
            return $this->result(false, 'temporarily_unavailable', 'The facility is temporarily unavailable during the requested period.');
        }

        return $this->result(true, 'available', 'The facility is open throughout the requested period.');
    }

    /** @return array{available: bool, code: string, message: string} */
    private function result(bool $available, string $code, string $message): array
    {
        return ['available' => $available, 'code' => $code, 'message' => $message];
    }
}
