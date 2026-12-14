<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace Tests\Feature;

use App\Http\Responses\XmlMessage;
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
                ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
                ->assertXmlPath('status', 'F')
                ->assertXmlPath('requestId', 'caller-1')
                ->assertXmlPath('message', 'Authentication is required.');
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $response->xml('timestamp'));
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
            ->assertXmlPath('status', 'F')
            ->assertXmlPath('requestId', 'report-check-7')
            ->assertXmlPath('message', 'Booking report not found.');

        $this->callService('GET', '/api/v1/reports/999', ['requestId' => '<script>alert(1)</script>'], 'reports-token')
            ->assertUnprocessable()
            ->assertXmlPath('status', 'F')
            ->assertXmlPath('requestId', null)
            ->assertXmlHas('errors.requestId')
            ->assertDontSee('script', false);
    }

    public function test_unknown_addresses_and_the_rate_limit_answer_in_the_shared_format(): void
    {
        $this->getXml('/api/v1/reports/not-a-number?requestId=lost-1')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertXmlPath('status', 'F')
            ->assertXmlPath('requestId', 'lost-1')
            ->assertXmlPath('message', 'The requested web service was not found.');

        // Failed sign-in attempts count toward the limit, so a token cannot be guessed quickly.
        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $this->getXml('/api/v1/facilities/availability?requestId=guess-'.$attempt)->assertUnauthorized();
        }

        $this->getXml('/api/v1/facilities/availability?requestId=guess-61')
            ->assertTooManyRequests()
            ->assertXmlPath('status', 'F')
            ->assertXmlPath('requestId', 'guess-61')
            ->assertXmlPath('message', 'Too many requests. Try again later.')
            ->assertHeader('Retry-After');
    }

    public function test_a_post_must_send_a_well_formed_xml_request_document(): void
    {
        config(['services.booking.attendance_token' => 'attendance-token']);
        $uri = '/api/v1/bookings/no-show';

        $this->withToken('attendance-token')->postJson($uri, ['bookingId' => 1, 'requestId' => 'json-1'])
            ->assertStatus(415)
            ->assertXmlPath('status', 'F')
            ->assertXmlPath('message', 'Send the request body as XML (Content-Type: application/xml).');

        $broken = '<request><bookingId type="integer">1</bookingId><requestId>broken-1</request>';
        $this->postRaw($uri, $broken)->assertStatus(400)
            ->assertXmlPath('message', 'The request body is not a well-formed XML <request> document.');

        $this->postRaw($uri, XmlMessage::response(['bookingId' => 1, 'requestId' => 'wrong-root-1']))->assertStatus(400);
        $this->postRaw($uri, '<request><bookingId type="integer">one</bookingId></request>')->assertStatus(400);

        // An external entity could read a file from the server (XXE), so any document type declaration is refused.
        $file = str_replace('\\', '/', base_path('composer.json'));
        $entity = '<?xml version="1.0"?><!DOCTYPE request [<!ENTITY file SYSTEM "file:///'.$file.'">]>'
            .'<request><bookingId type="integer">1</bookingId><requestId>&file;</requestId></request>';
        $this->postRaw($uri, $entity)->assertStatus(400)->assertDontSee('laravel/framework', false);

        $tooLarge = XmlMessage::request(['bookingId' => 1, 'requestId' => 'large-1', 'note' => str_repeat('a', 70000)]);
        $this->postRaw($uri, $tooLarge)->assertStatus(413)->assertXmlPath('message', 'The request body is too large.');
    }

    /** @param array<string, string> $data */
    private function callService(string $method, string $uri, array $data, ?string $token): TestResponse
    {
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $method === 'POST'
            ? $this->postXml($uri, $data, $headers)
            : $this->getXml($uri.'?'.http_build_query($data), $headers);
    }

    private function postRaw(string $uri, string $body): TestResponse
    {
        $server = $this->transformHeadersToServerVars(['Content-Type' => 'application/xml', 'Accept' => 'application/xml']);

        return $this->call('POST', $uri, [], [], [], $server, $body);
    }
}
