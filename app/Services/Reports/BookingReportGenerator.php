<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Services\Reports;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;

/**
 * Builder pattern Director: loads the bookings for the chosen filters and their attendance from the
 * Attendance module, then gives them to the builder in a fixed order. It only knows the ReportBuilder
 * interface, so a different builder can be swapped in without changing this class.
 *
 * @phpstan-import-type ReportSnapshot from ReportBuilder
 */
final class BookingReportGenerator
{
    public function __construct(
        private ReportAttendanceClient $attendance,
        private ReportBuilder $builder,
    ) {}

    /** @return ReportSnapshot */
    public function generate(
        CarbonImmutable $startsOn,
        CarbonImmutable $endsOn,
        ?int $facilityId,
        ?BookingStatus $bookingStatus,
    ): array {
        $timezone = FacilityAvailabilityFacade::TIMEZONE;
        $bookings = Booking::withTrashed()
            ->with('facility:id,name')
            ->whereBetween('booking_date', [
                $startsOn->setTimezone($timezone)->toDateString(),
                $endsOn->setTimezone($timezone)->toDateString(),
            ])
            ->when($facilityId !== null, fn ($query) => $query->where('facility_id', $facilityId))
            ->when($bookingStatus !== null, fn ($query) => $query->where('status', $bookingStatus->value))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $attendance = $this->attendance->forBookings($bookings, $facilityId);
        $this->builder->reset();
        foreach ($bookings as $booking) {
            $this->builder->addBooking($booking, $attendance[$booking->id] ?? null);
        }

        return $this->builder->build();
    }
}
