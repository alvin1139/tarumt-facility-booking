<?php

/**
 * Author: Wilson Tey
 * Module: Booking Reports
 */

namespace App\Services\Reports;

use App\Enums\AttendanceStatus;
use App\Http\Responses\XmlMessage;
use App\Models\Booking;
use App\Services\Facilities\FacilityAvailabilityFacade;
use App\Services\ServiceToken;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** @phpstan-type ReportAttendance array{status: string, check_in_at: ?string, check_out_at: ?string, usage_minutes: ?int} */
final class ReportAttendanceClient
{
    private const PAGE_SIZE = 50;

    private const TIME_FORMAT = 'Y-m-d\TH:i:sP';

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, ReportAttendance>
     */
    public function forBookings(Collection $bookings, ?int $facilityId): array
    {
        if ($bookings->isEmpty()) {
            return [];
        }

        $url = config('services.attendance.records_url');
        if (blank($url) && app()->environment('local', 'testing')) {
            return $this->localAttendance($bookings);
        }

        $secret = config('services.attendance.reports_token');
        $scheme = is_string($url) ? parse_url($url, PHP_URL_SCHEME) : null;
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array($scheme, ['http', 'https'], true)
            || ($scheme !== 'https' && ! app()->environment('local', 'testing'))
            || ! is_string($secret) || $secret === '') {
            throw $this->unavailable();
        }

        $client = Http::accept(XmlMessage::CONTENT_TYPE)->connectTimeout(2)->timeout(4)->withoutRedirecting();
        $bookingsById = $bookings->keyBy('id');
        $attendance = [];
        $seenBookingIds = [];

        foreach ($this->dateWindows($bookings) as [$from, $to]) {
            $query = ['from' => $from, 'to' => $to];
            if ($facilityId !== null) {
                $query['facilityId'] = $facilityId;
            }

            $page = 1;
            $total = null;
            do {
                $data = $this->requestPage($client, $url, $secret, $query, $page);
                $total ??= $data['total'];
                if ($data['total'] !== $total) {
                    throw $this->unavailable();
                }

                foreach ($data['records'] as $record) {
                    $bookingId = $record['bookingId'];
                    $zone = FacilityAvailabilityFacade::TIMEZONE;
                    $start = CarbonImmutable::parse($record['bookingStartsAt'])->setTimezone($zone);
                    $date = $start->toDateString();
                    if (isset($seenBookingIds[$bookingId]) || $date < $from || $date > $to
                        || ($facilityId !== null && $record['facilityId'] !== $facilityId)) {
                        throw $this->unavailable();
                    }
                    $seenBookingIds[$bookingId] = true;

                    $booking = $bookingsById->get($bookingId);
                    if ($booking === null) {
                        continue;
                    }
                    if ($record['facilityId'] !== $booking->facility_id
                        || $record['bookingReference'] !== $booking->booking_code
                        || ! $start->equalTo($booking->starts_at)
                        || ! CarbonImmutable::parse($record['bookingEndsAt'])->equalTo($booking->ends_at)) {
                        throw $this->unavailable();
                    }

                    $attendance[$bookingId] = [
                        'status' => $record['status'],
                        'check_in_at' => $this->reportingTime($record['checkInAt']),
                        'check_out_at' => $this->reportingTime($record['checkOutAt']),
                        'usage_minutes' => $record['durationMinutes'],
                    ];
                }
                $page++;
            } while ($data['hasMore']);
        }

        return $attendance;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, ReportAttendance>
     */
    private function localAttendance(Collection $bookings): array
    {
        $bookings->load('attendanceRecord');
        $attendance = [];
        $zone = FacilityAvailabilityFacade::TIMEZONE;

        foreach ($bookings as $booking) {
            $record = $booking->attendanceRecord;
            if ($record !== null) {
                $attendance[$booking->id] = [
                    'status' => $record->status->value,
                    'check_in_at' => $record->checked_in_at?->setTimezone($zone)->toIso8601String(),
                    'check_out_at' => $record->checked_out_at?->setTimezone($zone)->toIso8601String(),
                    'usage_minutes' => $record->usageMinutes(),
                ];
            }
        }

        return $attendance;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return list<array{string, string}>
     */
    private function dateWindows(Collection $bookings): array
    {
        $windows = [];
        $from = null;
        $to = null;
        $lastAllowedDate = null;

        foreach ($bookings->pluck('booking_date')->unique()->sort() as $date) {
            if ($from === null || $date > $lastAllowedDate) {
                if ($from !== null) {
                    $windows[] = [$from, $to];
                }
                $from = $date;
                $lastAllowedDate = CarbonImmutable::parse($date, FacilityAvailabilityFacade::TIMEZONE)->addDays(30)->toDateString();
            }
            $to = $date;
        }

        if ($from !== null) {
            $windows[] = [$from, $to];
        }

        return $windows;
    }

    /**
     * One page of attendance records. Each page is asked for with a new short-lived token, so a long report never
     * sends a token that has expired.
     *
     * @param  array{from: string, to: string, facilityId?: int}  $query
     * @return array{total: int, hasMore: bool, records: list<array{
     *     bookingId: int, bookingReference: string, facilityId: int, bookingStartsAt: string, bookingEndsAt: string,
     *     status: string, checkInAt: ?string, checkOutAt: ?string, durationMinutes: ?int
     * }>}
     */
    private function requestPage(PendingRequest $client, string $url, string $secret, array $query, int $page): array
    {
        $requestId = (string) Str::uuid();
        try {
            $response = $client->withToken((string) ServiceToken::issue($secret, 'api.attendance.records'))
                ->get($url, $query + ['page' => $page, 'requestId' => $requestId]);
        } catch (ConnectionException) {
            throw $this->unavailable();
        }

        $result = XmlMessage::readResponse($response->body());
        if (! $response->successful() || ! is_array($result) || Validator::make($result, [
            'status' => ['required', 'in:S'],
            'timestamp' => ['required', 'date_format:'.self::TIME_FORMAT],
            'requestId' => ['required', 'in:'.$requestId],
            'data' => ['required', 'array'],
            'data.page' => ['required', 'integer', 'min:1'],
            'data.total' => ['required', 'integer', 'min:0'],
            'data.hasMore' => ['required', 'boolean'],
            'data.records' => ['present', 'array', 'list', 'max:'.self::PAGE_SIZE],
            'data.records.*.bookingId' => ['required', 'integer', 'min:1'],
            'data.records.*.bookingReference' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'data.records.*.facilityId' => ['required', 'integer', 'min:1'],
            'data.records.*.bookingStartsAt' => ['required', 'date_format:'.self::TIME_FORMAT],
            'data.records.*.bookingEndsAt' => ['required', 'date_format:'.self::TIME_FORMAT],
            'data.records.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'data.records.*.checkInAt' => ['present', 'nullable', 'date_format:'.self::TIME_FORMAT],
            'data.records.*.checkOutAt' => ['present', 'nullable', 'date_format:'.self::TIME_FORMAT],
            'data.records.*.durationMinutes' => ['present', 'nullable', 'integer', 'min:0'],
        ])->fails()) {
            throw $this->unavailable();
        }

        $data = $result['data'];
        if ($data['page'] !== $page || ! is_int($data['total']) || ! is_bool($data['hasMore'])
            || $data['hasMore'] !== ($page * self::PAGE_SIZE < $data['total'])
            || count($data['records']) !== min(self::PAGE_SIZE, max(0, $data['total'] - ($page - 1) * self::PAGE_SIZE))) {
            throw $this->unavailable();
        }

        foreach ($data['records'] as $record) {
            if (! is_int($record['bookingId']) || ! is_int($record['facilityId'])
                || ($record['durationMinutes'] !== null && ! is_int($record['durationMinutes']))) {
                throw $this->unavailable();
            }
        }

        return $data;
    }

    private function reportingTime(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)
            ->setTimezone(FacilityAvailabilityFacade::TIMEZONE)
            ->toIso8601String();
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['report' => 'Attendance data is unavailable. Please try generating the report again.']);
    }
}
