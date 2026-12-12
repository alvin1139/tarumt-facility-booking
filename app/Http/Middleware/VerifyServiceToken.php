<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Http\Middleware;

use App\Http\Responses\ApiEnvelope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a module web service answer only callers that send the shared secret token for that service.
 * Usage on a route: ->middleware('service.token:services.facility.token') (the config key of the token).
 */
final class VerifyServiceToken
{
    public function handle(Request $request, Closure $next, string $tokenConfigKey): Response
    {
        $token = config($tokenConfigKey);

        // hash_equals compares in constant time, so response timing does not reveal how much of a guess was right.
        if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
            return ApiEnvelope::failure($request, ['message' => 'Authentication is required.'], 401);
        }

        return $next($request);
    }
}
