<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebServiceEnvelopeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, string}> */
    public static function services(): array
    {
        return [
            'facility availability' => ['GET', '/api/v1/facilities/availability', 'services.facility.token'],
            'booking confirmed slots' => ['GET', '/api/v1/bookings/confirmed-slots', 'services.booking.token'],
            'booking no-show' => ['POST', '/api/v1/bookings/no-show', 'services.booking.attendance_token'],
            'booking completed' => ['POST', '/api/v1/bookings/completed', 'services.booking.attendance_token'],
            'booking closure cancellations' => ['POST', '/api/v1/bookings/closure-cancellations', 'services.booking.token'],
            'attendance records' => ['GET', '/api/v1/attendance/records', 'services.attendance.reports_token'],
            'saved report' => ['GET', '/api/v1/reports/1', 'services.reports.token'],
        ];
    }

    #[DataProvider('services')]
    public function test_every_service_refuses_callers_without_its_token(string $method, string $uri, string $tokenKey): void
    {
        config([$tokenKey => 'the-right-token']);

        foreach ([null, 'a-wrong-token'] as $token) {
            $response = $this->callService($method, $uri, ['requestId' => 'caller-1'], $token)
                ->assertUnauthorized()
                ->assertJsonPath('status', 'F')
                ->assertJsonPath('requestId', 'caller-1')
                ->assertJsonPath('message', 'Authentication is required.');
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $response->json('timestamp'));
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        }

        // A service whose token was never configured refuses everyone, including an empty bearer token.
        config([$tokenKey => '']);
        $this->callService($method, $uri, ['requestId' => 'caller-2'], '')->assertUnauthorized();
    }

    public function test_failures_echo_a_valid_request_id_but_never_reflect_other_input(): void
    {
        config(['services.reports.token' => 'reports-token']);

        $this->callService('GET', '/api/v1/reports/999', ['requestId' => 'report-check-7'], 'reports-token')
            ->assertNotFound()
            ->assertJsonPath('status', 'F')
            ->assertJsonPath('requestId', 'report-check-7')
            ->assertJsonPath('message', 'Booking report not found.');

        $this->callService('GET', '/api/v1/reports/999', ['requestId' => '<script>alert(1)</script>'], 'reports-token')
            ->assertUnprocessable()
            ->assertJsonPath('status', 'F')
            ->assertJsonPath('requestId', null)
            ->assertJsonValidationErrors('requestId')
            ->assertDontSee('<script>', false);
    }

    public function test_unknown_addresses_and_the_rate_limit_answer_in_the_shared_format(): void
    {
        $this->getJson('/api/v1/reports/not-a-number?requestId=lost-1')
            ->assertNotFound()
            ->assertJsonPath('status', 'F')
            ->assertJsonPath('requestId', 'lost-1')
            ->assertJsonPath('message', 'The requested web service was not found.');

        // Failed sign-in attempts count toward the limit, so a token cannot be guessed quickly.
        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $this->getJson('/api/v1/facilities/availability?requestId=guess-'.$attempt)->assertUnauthorized();
        }

        $this->getJson('/api/v1/facilities/availability?requestId=guess-61')
            ->assertTooManyRequests()
            ->assertJsonPath('status', 'F')
            ->assertJsonPath('requestId', 'guess-61')
            ->assertJsonPath('message', 'Too many requests. Try again later.')
            ->assertHeader('Retry-After');
    }

    /** @param array<string, string> $data */
    private function callService(string $method, string $uri, array $data, ?string $token): TestResponse
    {
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $method === 'POST'
            ? $this->postJson($uri, $data, $headers)
            : $this->getJson($uri.'?'.http_build_query($data), $headers);
    }
}
