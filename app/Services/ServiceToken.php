<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Services;

use App\Enums\ServiceTokenStatus;
use Carbon\CarbonImmutable;

/**
 * Short-lived tokens for the module web services.
 *
 * Each *_TOKEN value in .env is a shared secret that never leaves the server. For every call, the calling module makes
 * a token that states when it expires and carries an HMAC-SHA256 signature, made with the secret, of the web service it
 * is for and that expiry time:
 *
 *     v1.<expiry as a Unix timestamp>.<signature as 64 hex characters>
 *
 * The providing module makes the same signature with its copy of the secret, and accepts the token only for that web
 * service and only until it expires (services.token_lifetime_seconds, 5 minutes by default). A token copied from a
 * request therefore stops working within minutes and cannot be used on another web service.
 */
final class ServiceToken
{
    private const VERSION = 'v1';

    /** How far apart the caller's and the provider's clocks may be. */
    private const CLOCK_SKEW_SECONDS = 30;

    /**
     * A token for one call to the web service named $service (its route name, such as api.bookings.no-show).
     * Null when the secret is not configured: the call then goes without a token, and the service refuses it.
     */
    public static function issue(mixed $secret, string $service): ?string
    {
        if (! is_string($secret) || $secret === '') {
            return null;
        }

        $expiresAt = CarbonImmutable::now()->getTimestamp() + self::lifetimeSeconds();

        return self::VERSION.'.'.$expiresAt.'.'.self::signature($secret, $service, $expiresAt);
    }

    /** Whether $token was made with $secret for the web service named $service, and is still within its lifetime. */
    public static function check(?string $token, mixed $secret, string $service): ServiceTokenStatus
    {
        $format = '/\A'.preg_quote(self::VERSION, '/').'\.(\d{1,12})\.([0-9a-f]{64})\z/';
        if (! is_string($secret) || $secret === '' || $service === '' || $token === null || preg_match($format, $token, $parts) !== 1) {
            return ServiceTokenStatus::Invalid;
        }

        $expiresAt = (int) $parts[1];
        // hash_equals compares in constant time, so response timing does not reveal how much of a guess was right.
        if (! hash_equals(self::signature($secret, $service, $expiresAt), $parts[2])) {
            return ServiceTokenStatus::Invalid;
        }

        $now = CarbonImmutable::now()->getTimestamp();
        if ($expiresAt > $now + self::lifetimeSeconds() + self::CLOCK_SKEW_SECONDS) {
            // Signed with the right secret, but made to last longer than the agreed lifetime.
            return ServiceTokenStatus::Invalid;
        }

        return $expiresAt <= $now ? ServiceTokenStatus::Expired : ServiceTokenStatus::Valid;
    }

    private static function signature(string $secret, string $service, int $expiresAt): string
    {
        return hash_hmac('sha256', self::VERSION.'|'.$service.'|'.$expiresAt, $secret);
    }

    private static function lifetimeSeconds(): int
    {
        return max(1, (int) config('services.token_lifetime_seconds', 300));
    }
}
