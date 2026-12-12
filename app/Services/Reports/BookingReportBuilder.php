<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Services\Reports;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\Facilities\FacilityAvailabilityFacade;

/**
 * Builder pattern concrete builder: assembles the summary counts, the per-facility breakdown
 * and the booking rows of a report, one booking at a time.
 *
 * @phpstan-import-type ReportAttendance from ReportAttendanceClient
 * @phpstan-import-type ReportSummary from ReportBuilder
 * @phpstan-import-type ReportFacility from ReportBuilder
 * @phpstan-import-type ReportRow from ReportBuilder
 * @phpstan-import-type ReportSnapshot from ReportBuilder
 */
final class BookingReportBuilder implements ReportBuilder
{
    /** @var ReportSummary */
    private array $summary;

    /** @var array<int, ReportFacility> */
    private array $facilities;

    /** @var list<ReportRow> */
    private array $rows;

    public function __construct()
    {
        $this->reset();
    }

    public function reset(): void
    {
        $this->summary = $this->emptyCounts() + ['checked_in' => 0];
        $this->facilities = [];
        $this->rows = [];
    }

    /** @param ReportAttendance|null $attendance */
    public function addBooking(Booking $booking, ?array $attendance): void
    {
        $status = $booking->status->value;
        $facilityId = $booking->facility_id;
        $facilityName = $booking->facility->name;
        $zone = FacilityAvailabilityFacade::TIMEZONE;

        $this->summary['total']++;
        $this->summary[$status]++;
        if (($attendance['check_in_at'] ?? null) !== null) {
            $this->summary['checked_in']++;
        }

        $this->facilities[$facilityId] ??= ['facility_id' => $facilityId, 'name' => $facilityName] + $this->emptyCounts();
        $this->facilities[$facilityId]['total']++;
        $this->facilities[$facilityId][$status]++;

        $this->rows[] = [
            'booking_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'facility' => $facilityName,
            'booking_date' => $booking->booking_date,
            'starts_at' => $booking->starts_at->setTimezone($zone)->toIso8601String(),
            'ends_at' => $booking->ends_at->setTimezone($zone)->toIso8601String(),
            'status' => $status,
            'attendance_status' => $attendance['status'] ?? null,
            'check_in_at' => $attendance['check_in_at'] ?? null,
            'check_out_at' => $attendance['check_out_at'] ?? null,
            'usage_minutes' => $attendance['usage_minutes'] ?? null,
        ];
    }

    /** @return ReportSnapshot */
    public function build(): array
    {
        $facilities = array_values($this->facilities);
        usort($facilities, static fn (array $first, array $second): int => $second['total'] <=> $first['total']
            ?: strnatcasecmp($first['name'], $second['name'])
            ?: $first['facility_id'] <=> $second['facility_id']);

        return ['summary' => $this->summary, 'facilities' => $facilities, 'rows' => $this->rows];
    }

    /**
     * A zero count for the total and for every booking status, so a new status is counted without changing this class.
     *
     * @return array<string, int>
     */
    private function emptyCounts(): array
    {
        $counts = ['total' => 0];
        foreach (BookingStatus::cases() as $status) {
            $counts[$status->value] = 0;
        }

        return $counts;
    }
}
