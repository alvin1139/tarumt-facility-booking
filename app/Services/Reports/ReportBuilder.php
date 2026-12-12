<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Services\Reports;

use App\Models\Booking;

/**
 * Builder pattern: the building steps every booking report builder provides.
 * The Director (BookingReportGenerator) only calls these steps, so it never depends on how a report is assembled.
 *
 * @phpstan-import-type ReportAttendance from ReportAttendanceClient
 *
 * @phpstan-type ReportSummary array{total: int, confirmed: int, cancelled: int, no_show: int, completed: int, checked_in: int}
 * @phpstan-type ReportFacility array{facility_id: int, name: string, total: int, confirmed: int, cancelled: int, no_show: int, completed: int}
 * @phpstan-type ReportRow array{
 *     booking_id: int, booking_code: string, facility: string, booking_date: string, starts_at: string,
 *     ends_at: string, status: string, attendance_status: ?string, check_in_at: ?string, check_out_at: ?string, usage_minutes: ?int
 * }
 * @phpstan-type ReportSnapshot array{summary: ReportSummary, facilities: list<ReportFacility>, rows: list<ReportRow>}
 */
interface ReportBuilder
{
    /** Starts a new, empty report, so one builder can assemble several reports. */
    public function reset(): void;

    /**
     * Adds one booking, with its attendance from the Attendance module, to the report.
     *
     * @param  ReportAttendance|null  $attendance
     */
    public function addBooking(Booking $booking, ?array $attendance): void;

    /**
     * Returns the finished report.
     *
     * @return ReportSnapshot
     */
    public function build(): array;
}
