<?php

/**
 * Author: Goh Jia Zhe
 * Module: Booking Management
 */

namespace App\Services\Bookings;

use App\Http\Responses\XmlMessage;
use App\Models\Facility;
use App\Services\Facilities\FacilityAvailabilityFacade;
use App\Services\ServiceToken;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FacilityOperatingTimeClient
{
    private const TIME_FORMAT = 'Y-m-d\TH:i:sP';

    public function __construct(private FacilityAvailabilityFacade $availability) {}

    /**
     * @return array{available: bool, code: string, message: string}
     */
    public function check(Facility $facility, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $url = config('services.facility.availability_url');
        if (blank($url) && app()->environment('local', 'testing')) {
            return $this->availability->check($facility, $start, $end);
        }

        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || (! app()->environment('local', 'testing') && parse_url($url, PHP_URL_SCHEME) !== 'https')) {
            throw $this->unavailable();
        }

        $request = Http::accept(XmlMessage::CONTENT_TYPE)->connectTimeout(2)->timeout(4)->withoutRedirecting();
        $token = ServiceToken::issue(config('services.facility.token'), 'api.facilities.availability');
        if ($token !== null) {
            $request->withToken($token);
        }

        $requestId = (string) Str::uuid();
        try {
            $response = $request->get($url, [
                'facilityId' => $facility->getKey(),
                'startsAt' => $start->toIso8601String(),
                'endsAt' => $end->toIso8601String(),
                'requestId' => $requestId,
            ]);
        } catch (ConnectionException) {
            throw $this->unavailable();
        }

        $result = XmlMessage::readResponse($response->body());
        if (! $response->successful() || ! is_array($result)) {
            throw $this->unavailable();
        }

        $validator = Validator::make($result, [
            'status' => ['required', 'in:S'],
            'timestamp' => ['required', 'date_format:'.self::TIME_FORMAT],
            'requestId' => ['sometimes', 'required', 'in:'.$requestId],
            'data.facilityId' => ['sometimes', 'required', 'integer', 'in:'.$facility->getKey()],
            'data.available' => ['required', 'boolean'],
            'data.code' => ['required', 'string', 'max:80'],
            'data.message' => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails() || ! is_bool($result['data']['available'])) {
            throw $this->unavailable();
        }

        ['available' => $available, 'code' => $code] = $result['data'];
        if ($available !== ($code === 'available')) {
            throw $this->unavailable();
        }

        $message = match ($code) {
            'available' => 'The facility is open throughout the requested period.',
            'outside_opening_hours' => 'The requested period is outside the facility opening hours.',
            'temporarily_unavailable' => 'The facility is temporarily unavailable during the requested period.',
            default => throw $this->unavailable(),
        };

        return ['available' => $available, 'code' => $code, 'message' => $message];
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages([
            'facility_id' => 'Facility availability could not be checked. Please try again shortly.',
        ]);
    }
}
