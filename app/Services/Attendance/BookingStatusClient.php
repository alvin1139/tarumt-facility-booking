<?php

/**
 * Author: Chan Soon Kit
 * Module: Attendance Management
 */

namespace App\Services\Attendance;

use App\Http\Responses\XmlMessage;
use App\Models\Booking;
use App\Services\Bookings\BookingService;
use App\Services\ServiceToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Consumes the Booking module web services that report attendance outcomes:
 * a missed booking (no-show) and a checked-out booking (completed).
 * Each call posts an XML <request> document and reads the XML <response> document.
 */
final class BookingStatusClient
{
    private const TIME_FORMAT = 'Y-m-d\TH:i:sP';

    public function __construct(
        private AttendanceService $attendance,
        private BookingService $bookings,
    ) {}

    /** @return bool True when this call marked the booking as a no-show. */
    public function recordNoShow(Booking $booking): bool
    {
        $url = config('services.booking.no_show_url');
        if (blank($url) && app()->environment('local', 'testing')) {
            return $this->attendance->recordMissed($booking);
        }

        return $this->post($url, 'api.bookings.no-show', $booking, 'no-show', [
            'data.status' => ['required', 'in:no_show'],
            'data.noShowAt' => ['required', 'date_format:'.self::TIME_FORMAT],
        ]);
    }

    /** @return bool True when this call completed the booking. */
    public function complete(Booking $booking): bool
    {
        $url = config('services.booking.completed_url');
        if (blank($url) && app()->environment('local', 'testing')) {
            return $this->bookings->complete($booking);
        }

        return $this->post($url, 'api.bookings.completed', $booking, 'completion', [
            'data.status' => ['required', 'in:completed'],
            'data.completedAt' => ['required', 'date_format:'.self::TIME_FORMAT],
        ]);
    }

    /**
     * Posts to the Booking web service named $routeName, with a short-lived token for that service.
     *
     * @param  array<string, list<string>>  $dataRules
     */
    private function post(mixed $url, string $routeName, Booking $booking, string $service, array $dataRules): bool
    {
        $token = ServiceToken::issue(config('services.booking.attendance_token'), $routeName);
        $scheme = is_string($url) ? parse_url($url, PHP_URL_SCHEME) : null;
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array($scheme, ['http', 'https'], true)
            || ($scheme !== 'https' && ! app()->environment('local', 'testing'))
            || $token === null) {
            throw new RuntimeException("The Booking {$service} service is not configured.");
        }

        $requestId = (string) Str::uuid();
        $body = XmlMessage::request(['bookingId' => $booking->id, 'requestId' => $requestId]);
        try {
            $response = Http::withBody($body, XmlMessage::CONTENT_TYPE)->accept(XmlMessage::CONTENT_TYPE)->withToken($token)
                ->connectTimeout(2)->timeout(4)->withoutRedirecting()
                ->post($url);
        } catch (ConnectionException) {
            throw new RuntimeException("The Booking {$service} service could not be reached.");
        }

        $result = XmlMessage::readResponse($response->body());
        if (! $response->successful() || ! is_array($result) || Validator::make($result, [
            'status' => ['required', 'in:S'],
            'timestamp' => ['required', 'date_format:'.self::TIME_FORMAT],
            'requestId' => ['required', 'in:'.$requestId],
            'data.bookingId' => ['required', 'integer', 'in:'.$booking->id],
            'data.processed' => ['required', 'boolean'],
        ] + $dataRules)->fails() || ! is_bool($result['data']['processed'])) {
            throw new RuntimeException("The Booking {$service} service returned an unsuccessful response.");
        }

        return $result['data']['processed'];
    }
}
