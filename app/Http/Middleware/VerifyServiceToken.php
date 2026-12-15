<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Http\Middleware;

use App\Enums\ServiceTokenStatus;
use App\Http\Responses\ApiEnvelope;
use App\Services\ServiceToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a module web service answer only callers that send a short-lived token made for this web service
 * (its route name) with the shared secret, and only until the token expires. See App\Services\ServiceToken.
 * Usage on a route: ->middleware('service.token:services.facility.token') (the config key of the secret).
 */
final class VerifyServiceToken
{
    public function handle(Request $request, Closure $next, string $secretConfigKey): Response
    {
        $service = (string) $request->route()?->getName();

        return match (ServiceToken::check($request->bearerToken(), config($secretConfigKey), $service)) {
            ServiceTokenStatus::Valid => $next($request),
            ServiceTokenStatus::Expired => ApiEnvelope::failure($request, ['message' => 'The service token has expired.'], 401),
            ServiceTokenStatus::Invalid => ApiEnvelope::failure($request, ['message' => 'Authentication is required.'], 401),
        };
    }
}
