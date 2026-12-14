<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Http\Middleware;

use App\Http\Responses\ApiEnvelope;
use App\Http\Responses\XmlMessage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the XML <request> document another module posts to a web service, so the controller validates its fields
 * like any other input. A body that is not XML, is too large or is not a well-formed <request> document is refused.
 */
final class ReadXmlRequestBody
{
    /** A module request holds a few short fields, so a larger body is refused before it is parsed. */
    private const MAX_BYTES = 65536;

    /** @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response
    {
        $body = $request->getContent();
        if ($request->isMethodSafe() || trim($body) === '') {
            return $next($request);
        }

        if ($request->getContentTypeFormat() !== 'xml') {
            return ApiEnvelope::failure($request, ['message' => 'Send the request body as XML (Content-Type: application/xml).'], 415);
        }

        if (strlen($body) > self::MAX_BYTES) {
            return ApiEnvelope::failure($request, ['message' => 'The request body is too large.'], 413);
        }

        $fields = XmlMessage::readRequest($body);
        if ($fields === null) {
            return ApiEnvelope::failure($request, ['message' => 'The request body is not a well-formed XML <request> document.'], 400);
        }

        // As Laravel does for form and JSON input, surrounding spaces are removed and an empty text counts as missing.
        array_walk_recursive($fields, static function (mixed &$value): void {
            if (is_string($value)) {
                $value = trim($value);
                if ($value === '') {
                    $value = null;
                }
            }
        });
        $request->request->replace($fields);

        return $next($request);
    }
}
