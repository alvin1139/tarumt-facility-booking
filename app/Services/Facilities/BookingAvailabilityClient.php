<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Services\Facilities;

use App\Http\Responses\XmlMessage;
use App\Models\Facility;
use App\Services\Bookings\BookingService;
use App\Services\Bookings\ConfirmedBookingSlots;
use App\Services\ServiceToken;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Consumes the Booking module web services that the Facility module needs before it changes a schedule.
 * It reads each XML <response> document, and posts an XML <request> document to cancel bookings for a closure.
 */
class BookingAvailabilityClient
{
    private const TIME_FORMAT = 'Y-m-d\TH:i:sP';

    private const CHECK_FAILED = 'The confirmed bookings could not be checked. Try again after the booking service is available.';

    private const CANCEL_FAILED = 'The booking service did not confirm the cancellations, so the closure was not saved. '
        .'Try again when it is available; any booking it already cancelled stays cancelled.';

    public function __construct(
        private ConfirmedBookingSlots $bookingSlots,
        private BookingService $bookingService,
    ) {}

    /** @return list<array{start: CarbonImmutable, end: CarbonImmutable}> */
    public function confirmedSlots(Facility $facility): array
    {
        $url = config('services.booking.confirmed_slots_url');
        if (blank($url)) {
            if (app()->environment('local', 'testing')) {
                return Schema::hasTable('bookings') ? $this->bookingSlots->forFacility($facility) : [];
            }

            throw $this->unavailable(self::CHECK_FAILED);
        }

        $requestId = (string) Str::uuid();
        try {
            $response = $this->client($url, 'api.bookings.confirmed-slots', self::CHECK_FAILED)->get($url, [
                'facilityId' => $facility->id,
                'requestId' => $requestId,
            ]);
        } catch (ConnectionException) {
            throw $this->unavailable(self::CHECK_FAILED);
        }

        $result = XmlMessage::readResponse($response->body());
        if (! $response->successful() || ! is_array($result)) {
            throw $this->unavailable(self::CHECK_FAILED);
        }

        $validator = Validator::make($result, [
            'status' => ['required', 'in:S'],
            'timestamp' => ['required', 'date_format:'.self::TIME_FORMAT],
            'requestId' => ['sometimes', 'required', 'in:'.$requestId],
            'data.facilityId' => ['sometimes', 'required', 'integer', 'in:'.$facility->getKey()],
            'data.bookings' => ['present', 'array', 'list'],
            'data.bookings.*.startsAt' => ['required', 'date_format:'.self::TIME_FORMAT],
            'data.bookings.*.endsAt' => ['required', 'date_format:'.self::TIME_FORMAT],
        ]);
        if ($validator->fails()) {
            throw $this->unavailable(self::CHECK_FAILED);
        }

        $now = CarbonImmutable::now();
        $slots = [];
        foreach ($validator->validated()['data']['bookings'] as $booking) {
            $start = CarbonImmutable::createFromFormat(self::TIME_FORMAT, $booking['startsAt']);
            $end = CarbonImmutable::createFromFormat(self::TIME_FORMAT, $booking['endsAt']);
            if ($end <= $start) {
                throw $this->unavailable(self::CHECK_FAILED);
            }

            if ($end > $now) {
                $slots[] = ['start' => $start, 'end' => $end];
            }
        }

        return $slots;
    }

    /**
     * Asks the Booking module to cancel the confirmed bookings that overlap an emergency closure.
     *
     * @return int The number of bookings cancelled.
     */
    public function cancelForClosure(Facility $facility, CarbonImmutable $start, CarbonImmutable $end, string $reason): int
    {
        $url = config('services.booking.closure_cancellations_url');
        if (blank($url)) {
            if (! app()->environment('local', 'testing')) {
                throw $this->unavailable(self::CANCEL_FAILED);
            }

            try {
                return $this->bookingService->cancelForClosure($facility, $start, $end, $reason)->count();
            } catch (ValidationException $exception) {
                throw $this->unavailable($exception->validator->errors()->first());
            }
        }

        $requestId = (string) Str::uuid();
        $body = XmlMessage::request([
            'facilityId' => $facility->id,
            'startsAt' => $start->toIso8601String(),
            'endsAt' => $end->toIso8601String(),
            'reason' => $reason,
            'requestId' => $requestId,
        ]);
        try {
            $response = $this->client($url, 'api.bookings.closure-cancellations', self::CANCEL_FAILED)
                ->withBody($body, XmlMessage::CONTENT_TYPE)->post($url);
        } catch (ConnectionException) {
            throw $this->unavailable(self::CANCEL_FAILED);
        }

        $result = XmlMessage::readResponse($response->body());
        if ($response->status() === 409 && is_string($result['message'] ?? null)) {
            // The Booking module refused, for example because one of the bookings has already started.
            throw $this->unavailable(Str::limit($result['message'], 255));
        }

        if (! $response->successful() || ! is_array($result) || Validator::make($result, [
            'status' => ['required', 'in:S'],
            'timestamp' => ['required', 'date_format:'.self::TIME_FORMAT],
            'requestId' => ['required', 'in:'.$requestId],
            'data.facilityId' => ['required', 'integer', 'in:'.$facility->getKey()],
            'data.cancelled' => ['present', 'array', 'list'],
            'data.cancelled.*.bookingId' => ['required', 'integer', 'min:1'],
            'data.cancelled.*.bookingReference' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
        ])->fails()) {
            throw $this->unavailable(self::CANCEL_FAILED);
        }

        return count($result['data']['cancelled']);
    }

    /**
     * A request to the Booking web service named $service (its route name), with a short-lived token for that service.
     * Refused unless the URL is http(s), and https outside local development.
     */
    private function client(mixed $url, string $service, string $failure): PendingRequest
    {
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || (! app()->environment('local', 'testing') && parse_url($url, PHP_URL_SCHEME) !== 'https')) {
            throw $this->unavailable($failure);
        }

        $request = Http::accept(XmlMessage::CONTENT_TYPE)->connectTimeout(2)->timeout(4)->withoutRedirecting();
        $token = ServiceToken::issue(config('services.booking.token'), $service);
        if ($token !== null) {
            $request->withToken($token);
        }

        return $request;
    }

    private function unavailable(string $message): ValidationException
    {
        return ValidationException::withMessages(['schedule' => $message]);
    }
}
