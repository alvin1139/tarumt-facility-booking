<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

use App\Http\Middleware\ReadXmlRequestBody;
use App\Http\Middleware\VerifyServiceToken;
use App\Http\Responses\ApiEnvelope;
use App\Http\Responses\XmlMessage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'service.token' => VerifyServiceToken::class,
            'xml.request' => ReadXmlRequestBody::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Errors raised before a module controller runs (rate limit, unknown address, server error)
        // still answer with the shared XML envelope.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if (! $request->is('api/*') || $response->getStatusCode() < 400) {
                return $response;
            }

            if (str_starts_with((string) $response->headers->get('Content-Type'), XmlMessage::CONTENT_TYPE)) {
                return $response;
            }

            $code = $response->getStatusCode();
            $envelope = ApiEnvelope::failure($request, ['message' => match ($code) {
                404 => 'The requested web service was not found.',
                429 => 'Too many requests. Try again later.',
                default => 'The request could not be processed.',
            }], $code);
            $envelope->headers->add(array_intersect_key($response->headers->all(), array_flip([
                'retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining',
            ])));

            return $envelope;
        });
    })->create();
