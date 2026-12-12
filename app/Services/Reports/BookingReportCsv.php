<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Services\Reports;

use App\Enums\AttendanceStatus;
use App\Enums\BookingStatus;
use App\Models\BookingReport;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BookingReportCsv
{
    public function download(BookingReport $report): StreamedResponse
    {
        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new RuntimeException('Could not open the report download.');
            }

            try {
                fwrite($stream, "\xEF\xBB\xBF");
                $this->writeSnapshot($stream, $report);
            } finally {
                fclose($stream);
            }
        }, "booking-report-{$report->id}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param resource $stream */
    private function writeSnapshot($stream, BookingReport $report): void
    {
        $results = $report->results;
        $summary = $results['summary'];
        $this->write($stream, ['Report', $report->name]);
        $this->write($stream, ['Booking dates', $report->starts_on->toDateString(), $report->ends_on->toDateString()]);
        $this->write($stream, ['Generated at (MYT)', $report->generated_at->format('Y-m-d H:i:s')]);
        $this->write($stream, []);
        // Reports saved before a status existed have no count for it, so a missing count is written as 0.
        $statuses = BookingStatus::cases();
        $this->write($stream, ['Metric', 'Count']);
        $this->write($stream, ['Total bookings', $summary['total']]);
        foreach ($statuses as $status) {
            $this->write($stream, [$status->label(), $summary[$status->value] ?? 0]);
        }
        $this->write($stream, ['Recorded check-ins', $summary['checked_in']]);
        $this->write($stream, []);
        $this->write($stream, ['Facility', 'Total', ...array_map(static fn (BookingStatus $status): string => $status->label(), $statuses)]);
        foreach ($results['facilities'] as $facility) {
            $this->write($stream, [
                $facility['name'],
                $facility['total'],
                ...array_map(static fn (BookingStatus $status): int => $facility[$status->value] ?? 0, $statuses),
            ]);
        }

        $this->write($stream, []);
        $this->write($stream, [
            'Booking code', 'Facility', 'Booking date', 'Start (MYT)', 'End (MYT)',
            'Booking status', 'Attendance status', 'Check-in (MYT)', 'Check-out (MYT)', 'Usage (minutes)',
        ]);
        foreach ($results['rows'] as $row) {
            $this->write($stream, [
                $row['booking_code'],
                $row['facility'],
                $row['booking_date'],
                substr($row['starts_at'], 11, 5),
                substr($row['ends_at'], 11, 5),
                BookingStatus::from($row['status'])->label(),
                $row['attendance_status'] === null ? null : AttendanceStatus::from($row['attendance_status'])->label(),
                $this->localDateTime($row['check_in_at']),
                $this->localDateTime($row['check_out_at']),
                $row['usage_minutes'],
            ]);
        }
    }

    /**
     * @param  resource  $stream
     * @param  list<int|string|null>  $fields
     */
    private function write($stream, array $fields): void
    {
        $fields = array_map(fn (int|string|null $field): int|string|null => $this->safeCell($field), $fields);
        fputcsv($stream, $fields, escape: '', eol: "\r\n");
    }

    private function safeCell(int|string|null $value): int|string|null
    {
        if (is_string($value) && preg_match('/\A(?:[\s\p{Cf}]*[=+\-@＝＋－＠]|[\t\r\n])/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    private function localDateTime(?string $time): ?string
    {
        return $time === null ? null : str_replace('T', ' ', substr($time, 0, 19));
    }
}
