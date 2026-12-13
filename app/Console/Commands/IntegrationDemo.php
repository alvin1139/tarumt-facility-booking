<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Console\Commands;

use App\Models\BookingReport;
use App\Models\Facility;
use App\Services\Facilities\FacilityAvailabilityFacade;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ValueError;

#[Signature('integration:demo')]
#[Description('Check the four module APIs on the running module API server (port 8001)')]
class IntegrationDemo extends Command
{
    /** The module API server that start-system.bat starts; the modules call each other's web services here. */
    private const API_SERVER_ORIGIN = 'http://127.0.0.1:8001';

    public function handle(): int
    {
        $facilityId = Facility::query()->orderBy('id')->value('id');
        $reportId = BookingReport::query()->latest('id')->value('id');
        $facilityToken = config('services.facility.token');
        $bookingToken = config('services.booking.token');
        $attendanceToken = config('services.attendance.reports_token');
        $reportToken = config('services.reports.token');
        $today = CarbonImmutable::today(FacilityAvailabilityFacade::TIMEZONE);
        $startsAt = $today->addDay()->setHour(10);

        $rows = [
            $this->check('/api/v1/facilities/availability', [
                'facilityId' => $facilityId,
                'startsAt' => $startsAt->toIso8601String(),
                'endsAt' => $startsAt->addHour()->toIso8601String(),
            ], token: $facilityToken, skip: match (true) {
                $facilityId === null => 'Add a facility first.',
                ! $facilityToken => 'Configure the Facility API token.',
                default => null,
            }),
            $this->check('/api/v1/bookings/confirmed-slots', [
                'facilityId' => $facilityId,
            ], token: $bookingToken, skip: match (true) {
                $facilityId === null => 'Add a facility first.',
                ! $bookingToken => 'Configure the Booking API token.',
                default => null,
            }),
            $this->check('/api/v1/attendance/records', [
                'from' => $today->subDays(6)->toDateString(),
                'to' => $today->toDateString(),
            ], token: $attendanceToken, skip: $attendanceToken ? null : 'Configure the Attendance API token.'),
            $this->check('/api/v1/reports/'.($reportId ?? '{report}'), [],
                token: $reportToken,
                skip: match (true) {
                    $reportId === null => 'Save a booking report first.',
                    ! $reportToken => 'Configure the Reports API token.',
                    default => null,
                }),
        ];

        $this->line('Read-only API demo for '.self::API_SERVER_ORIGIN);
        $this->table(['Endpoint', 'requestId', 'status', 'timestamp (UTC)', 'Result'], $rows);

        return in_array(false, array_map(fn (array $row): bool => $row[4] === 'HTTP 200', $rows), true)
            ? self::FAILURE
            : self::SUCCESS;
    }

    /**
     * @param  array<string, int|string|null>  $query
     * @return array{string, string, string, string, string}
     */
    private function check(string $path, array $query, ?string $token = null, ?string $skip = null): array
    {
        $endpoint = 'GET '.$path;
        if ($skip !== null) {
            return [$endpoint, '-', 'SKIP', '-', $skip];
        }

        $requestId = (string) Str::uuid();
        $client = Http::acceptJson()->withoutRedirecting()
            ->withOptions(['proxy' => ''])->connectTimeout(2)->timeout(5);
        if ($token !== null) {
            $client->withToken($token);
        }

        try {
            $response = $client->get(self::API_SERVER_ORIGIN.$path, ['requestId' => $requestId] + $query);
        } catch (ConnectionException) {
            return [$endpoint, $requestId, '-', '-', 'Start the system with start-system.bat (module API server on port 8001) and retry.'];
        }

        $status = $response->json('status');
        $timestamp = $this->utcTimestamp($response->json('timestamp'));
        $matchesId = $response->json('requestId') === $requestId;
        $result = 'HTTP '.$response->status();
        if ($response->status() === 200 && ($status !== 'S' || $timestamp === '-' || ! $matchesId)) {
            $result .= ' (invalid response envelope)';
        }

        return [
            $endpoint,
            $matchesId ? $requestId : '-',
            in_array($status, ['S', 'F', 'E'], true) ? $status : '-',
            $timestamp,
            $result,
        ];
    }

    private function utcTimestamp(mixed $timestamp): string
    {
        if (! is_string($timestamp)) {
            return '-';
        }

        try {
            $parsed = DateTimeImmutable::createFromFormat(DATE_ATOM, $timestamp);
        } catch (ValueError) {
            return '-';
        }

        return $parsed && $parsed->format(DATE_ATOM) === $timestamp && $parsed->getOffset() === 0
            ? $timestamp
            : '-';
    }
}
