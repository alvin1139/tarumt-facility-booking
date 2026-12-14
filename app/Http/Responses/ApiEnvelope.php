<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Http\Responses;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The interface agreement (IFA) shared by every module web service.
 *
 * Request: requestId and/or timestamp, in the query string of a GET or in the XML <request> body of a POST.
 * Response: an XML <response> document (see XmlMessage) with status (S = success, F = failed request,
 * E = server error), timestamp in UTC, the caller's requestId, then data, message or errors.
 */
final class ApiEnvelope
{
    public const TIME_FORMAT = 'Y-m-d\TH:i:sP';

    /** Validation rules for the IFA fields every request must carry. */
    public const REQUEST_RULES = [
        'requestId' => ['required_without:timestamp', 'nullable', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_.-]+$/D'],
        'timestamp' => ['required_without:requestId', 'nullable', 'date_format:'.self::TIME_FORMAT],
    ];

    /** @param array<string, mixed> $data */
    public static function success(Request $request, array $data, int $httpStatus = 200): Response
    {
        return self::respond($request, 'S', ['data' => $data], $httpStatus);
    }

    /** @param array<string, mixed> $details A message or validation errors. */
    public static function failure(Request $request, array $details, int $httpStatus): Response
    {
        return self::respond($request, $httpStatus >= 500 ? 'E' : 'F', $details, $httpStatus);
    }

    /** @param array<string, mixed> $body */
    public static function respond(Request $request, string $status, array $body, int $httpStatus): Response
    {
        $envelope = [
            'status' => $status,
            'timestamp' => CarbonImmutable::now('UTC')->toIso8601String(),
            'requestId' => self::requestId($request),
        ] + $body;

        return response(XmlMessage::response($envelope), $httpStatus, [
            'Content-Type' => XmlMessage::CONTENT_TYPE.'; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** The caller's requestId, echoed only when it has the agreed format so other input is never reflected. */
    public static function requestId(Request $request): ?string
    {
        $requestId = $request->input('requestId');

        return is_string($requestId) && preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $requestId) === 1 ? $requestId : null;
    }
}
