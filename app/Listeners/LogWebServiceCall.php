<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Listeners;

use App\Http\Responses\XmlMessage;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Records every call one module makes to another module's web service in storage/logs/webservice.log,
 * so each XML request and response can be shown as evidence of the data exchange. Credentials are never written.
 */
class LogWebServiceCall
{
    /** @var array<string, array{consumer: string, provider: string}> */
    private const SERVICES = [
        '#^/api/v1/facilities/availability$#' => ['consumer' => 'Booking Management', 'provider' => 'Facility Management'],
        '#^/api/v1/bookings/confirmed-slots$#' => ['consumer' => 'Facility Management', 'provider' => 'Booking Management'],
        '#^/api/v1/bookings/no-show$#' => ['consumer' => 'Attendance Management', 'provider' => 'Booking Management'],
        '#^/api/v1/bookings/completed$#' => ['consumer' => 'Attendance Management', 'provider' => 'Booking Management'],
        '#^/api/v1/bookings/closure-cancellations$#' => ['consumer' => 'Facility Management', 'provider' => 'Booking Management'],
        '#^/api/v1/attendance/records$#' => ['consumer' => 'Booking Reports', 'provider' => 'Attendance Management'],
        '#^/api/v1/reports/\d+$#' => ['consumer' => 'API client', 'provider' => 'Booking Reports'],
    ];

    public function handleResponseReceived(ResponseReceived $event): void
    {
        $service = $this->service($event->request);
        if ($service === null) {
            return;
        }

        $body = XmlMessage::readResponse($event->response->body()) ?? [];
        $seconds = $event->response->handlerStats()['total_time'] ?? null;

        Log::channel('webservice')->info($this->summary($event->request, $service), [
            'request' => $this->requestDetails($event->request),
            'response' => [
                'httpStatus' => $event->response->status(),
                'status' => $body['status'] ?? null,
                'requestId' => $body['requestId'] ?? null,
                'timestamp' => $body['timestamp'] ?? null,
                'durationMs' => is_numeric($seconds) ? (int) round($seconds * 1000) : null,
                'body' => $this->excerpt($event->response->body()),
            ],
        ]);
    }

    public function handleConnectionFailed(ConnectionFailed $event): void
    {
        $service = $this->service($event->request);
        if ($service === null) {
            return;
        }

        Log::channel('webservice')->warning($this->summary($event->request, $service), [
            'request' => $this->requestDetails($event->request),
            'error' => 'The API server did not respond. Check that it is running on the configured port.',
        ]);
    }

    /** @return array{consumer: string, provider: string}|null */
    private function service(Request $request): ?array
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        foreach (self::SERVICES as $pattern => $service) {
            if (preg_match($pattern, $path) === 1) {
                return $service;
            }
        }

        return null;
    }

    /** @param array{consumer: string, provider: string} $service */
    private function summary(Request $request, array $service): string
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return "{$service['consumer']} -> {$service['provider']}: {$request->method()} {$path}";
    }

    /** @return array{method: string, url: string, body?: string} The body is the XML <request> document a POST sent. */
    private function requestDetails(Request $request): array
    {
        $details = ['method' => $request->method(), 'url' => $request->url()];
        if ($request->method() !== 'GET') {
            $details['body'] = $this->excerpt($request->body());
        }

        return $details;
    }

    /** The start of a message body, with the line breaks between XML elements removed so each call stays on one log line. */
    private function excerpt(string $body): string
    {
        return Str::limit((string) preg_replace('/>\s+</', '><', trim($body)), 500);
    }
}
