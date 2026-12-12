<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Models\Facility;
use App\Services\Facilities\BookingAvailabilityClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WebServiceLogTest extends TestCase
{
    use RefreshDatabase;

    private const SLOTS_URL = 'http://127.0.0.1:8001/api/v1/bookings/confirmed-slots';

    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'webservice-test-'.Str::random(12).'.log';
        config([
            'logging.channels.webservice.path' => $this->logPath,
            'logging.channels.webservice.level' => 'info',
            'services.booking.confirmed_slots_url' => self::SLOTS_URL,
            'services.booking.token' => 'private-booking-token',
        ]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if (is_file($this->logPath)) {
            unlink($this->logPath);
        }

        parent::tearDown();
    }

    public function test_a_module_call_is_logged_with_both_modules_and_the_response_envelope(): void
    {
        $facility = Facility::factory()->create();
        Http::fake([self::SLOTS_URL.'*' => function (Request $request) use ($facility) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return Http::response([
                'status' => 'S',
                'timestamp' => '2026-12-12T02:00:00+00:00',
                'requestId' => $query['requestId'],
                'data' => ['facilityId' => $facility->id, 'bookings' => []],
            ]);
        }]);

        app(BookingAvailabilityClient::class)->confirmedSlots($facility);

        $sentRequest = Http::recorded()[0][0];
        parse_str((string) parse_url($sentRequest->url(), PHP_URL_QUERY), $query);
        $log = (string) file_get_contents($this->logPath);

        $this->assertStringContainsString('INFO: Facility Management -> Booking Management: GET /api/v1/bookings/confirmed-slots', $log);
        $this->assertStringContainsString('"requestId":"'.$query['requestId'].'"', $log);
        $this->assertStringContainsString('"httpStatus":200', $log);
        $this->assertStringContainsString('"status":"S"', $log);
        $this->assertStringContainsString('"timestamp":"2026-12-12T02:00:00+00:00"', $log);
        $this->assertStringNotContainsString('private-booking-token', $log);
    }

    public function test_an_unreachable_api_server_is_logged_as_a_warning(): void
    {
        $facility = Facility::factory()->create();
        Http::fake([self::SLOTS_URL.'*' => Http::failedConnection()]);

        try {
            app(BookingAvailabilityClient::class)->confirmedSlots($facility);
            $this->fail('The client should report that the booking service is unavailable.');
        } catch (ValidationException) {
            // The client turns the failed connection into a validation message for staff.
        }

        $log = (string) file_get_contents($this->logPath);
        $this->assertStringContainsString('WARNING: Facility Management -> Booking Management: GET /api/v1/bookings/confirmed-slots', $log);
        $this->assertStringContainsString('The API server did not respond.', $log);
    }

    public function test_requests_that_are_not_module_web_services_are_not_logged(): void
    {
        Http::fake(['https://example.test/*' => Http::response(['status' => 'S'])]);

        Http::get('https://example.test/api/v2/other');

        $this->assertFileDoesNotExist($this->logPath);
    }
}
