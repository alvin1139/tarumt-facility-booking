<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\BookingReport;
use App\Models\Facility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class IntegrationDemoTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshIsolatedDatabase;
    }

    public function refreshDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Integration demo tests require an in-memory SQLite database.');
        }

        $this->refreshIsolatedDatabase();
    }

    public function test_demo_checks_each_api_without_showing_credentials_or_record_data(): void
    {
        $facility = Facility::factory()->create();
        $report = BookingReport::factory()->create();
        $timestamp = '2026-12-06T08:00:00+00:00';
        config([
            'services.facility.token' => 'private-facility-token',
            'services.booking.token' => 'private-booking-token',
            'services.attendance.reports_token' => 'private-attendance-token',
            'services.reports.token' => 'private-reports-token',
        ]);

        // Each path, with the secret and the web service (route name) its short-lived token must be made for.
        $paths = [
            '/api/v1/facilities/availability' => ['private-facility-token', 'api.facilities.availability'],
            '/api/v1/bookings/confirmed-slots' => ['private-booking-token', 'api.bookings.confirmed-slots'],
            '/api/v1/attendance/records' => ['private-attendance-token', 'api.attendance.records'],
            '/api/v1/reports/'.$report->id => ['private-reports-token', 'api.reports.show'],
        ];
        Http::preventStrayRequests();
        Http::fake(collect($paths)->mapWithKeys(fn (array $auth, string $path) => [
            'http://127.0.0.1:8001'.$path.'?*' => function (Request $request) use ($auth, $timestamp) {
                $this->assertSame('GET', $request->method());
                $this->assertTrue(self::sentServiceToken($request, ...$auth));
                $this->assertSame(['application/xml'], $request->header('Accept'));
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                return self::xmlResponse([
                    'status' => 'S',
                    'requestId' => $query['requestId'],
                    'timestamp' => $timestamp,
                    'data' => ['name' => 'private-record-data'],
                ]);
            },
        ])->all());

        $this->assertSame(0, Artisan::call('integration:demo'));
        $output = Artisan::output();
        $this->assertStringContainsString('Read-only API demo for http://127.0.0.1:8001', $output);
        foreach (array_keys($paths) as $path) {
            $this->assertStringContainsString('GET '.$path, $output);
        }
        $this->assertStringContainsString($timestamp, $output);
        $this->assertStringNotContainsString('private-facility-token', $output);
        $this->assertStringNotContainsString('private-booking-token', $output);
        $this->assertStringNotContainsString('private-attendance-token', $output);
        $this->assertStringNotContainsString('private-reports-token', $output);
        $this->assertStringNotContainsString('private-record-data', $output);

        $this->assertSame(0, Artisan::call('integration:demo', ['--xml' => true]));
        $output = Artisan::output();
        $this->assertStringContainsString('<status>S</status>', $output);
        $this->assertStringContainsString('<name>private-record-data</name>', $output);
        $this->assertStringNotContainsString('private-reports-token', $output);

        Http::assertSentCount(8);
        $request = Http::recorded()[0][0];
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $this->assertSame((string) $facility->id, $query['facilityId']);
        $this->assertArrayHasKey('startsAt', $query);
        $this->assertArrayHasKey('endsAt', $query);
    }

    public function test_demo_reports_an_invalid_response_and_skips_endpoints_without_sample_data(): void
    {
        config(['services.attendance.reports_token' => 'private-attendance-token']);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8001/api/v1/attendance/records?*' => self::xmlResponse([
            'status' => 'S',
            'requestId' => 'different-request-id',
            'timestamp' => '2026-12-06T08:00:00+00:00',
        ])]);

        $this->artisan('integration:demo')
            ->expectsOutputToContain('Add a facility first.')
            ->expectsOutputToContain('HTTP 200 (invalid response envelope)')
            ->expectsOutputToContain('Save a booking report first.')
            ->doesntExpectOutputToContain('different-request-id')
            ->assertFailed();

        Http::assertSentCount(1);
    }

    public function test_demo_flags_an_answer_that_is_not_an_xml_response_document(): void
    {
        config(['services.attendance.reports_token' => 'private-attendance-token']);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8001/api/v1/attendance/records?*' => Http::response([
            'status' => 'S',
            'timestamp' => '2026-12-06T08:00:00+00:00',
        ])]);

        $this->artisan('integration:demo')
            ->expectsOutputToContain('HTTP 200 (not an XML response document)')
            ->assertFailed();
    }

    public function test_demo_says_how_to_start_the_api_server_when_it_is_not_running(): void
    {
        config(['services.attendance.reports_token' => 'private-attendance-token']);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8001/*' => Http::failedConnection()]);

        $this->artisan('integration:demo')
            ->expectsOutputToContain('Start the system with start-system.bat (module API server on port 8001) and retry.')
            ->assertFailed();
    }
}
