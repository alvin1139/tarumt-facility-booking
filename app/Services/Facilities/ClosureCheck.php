<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Services\Facilities;

use App\Models\Facility;
use Carbon\CarbonImmutable;

class ClosureCheck
{
    /**
     * Check for overlap using half-open ranges: their end time is excluded.
     */
    public function overlaps(Facility $facility, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $endComparison = $end->microsecond > 0 ? '<=' : '<';

        return $facility->unavailablePeriods()
            ->where('starts_at', $endComparison, $end->toDateTimeString())
            ->where('ends_at', '>', $start->toDateTimeString())
            ->exists();
    }
}
