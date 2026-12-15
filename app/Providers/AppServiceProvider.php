<?php

/**
 * Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
 * Module: Shared (all modules)
 */

namespace App\Providers;

use App\Models\User;
use App\Services\Reports\BookingReportBuilder;
use App\Services\Reports\ReportBuilder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Booking Reports: the report Director receives this concrete builder through the ReportBuilder interface.
        $this->app->bind(ReportBuilder::class, BookingReportBuilder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-facilities', static fn (User $user): bool => $user->is_facility_staff === true);
        Gate::define('manage-attendance', static fn (User $user): bool => $user->is_facility_staff === true);
        Gate::define('manage-reports', static fn (User $user): bool => $user->is_facility_staff === true);
        // Staff can look at every booking but cannot make bookings. A visitor who is not signed in may still
        // follow a booking link, which takes them to the sign-in page first.
        Gate::define('view-all-bookings', static fn (User $user): bool => $user->is_facility_staff === true);
        Gate::define('make-bookings', static fn (?User $user): bool => $user?->is_facility_staff !== true);

        // Each rate limit has a name, so each keeps its own counter. A plain "throttle:8,1" shares one counter
        // per IP address (or per signed-in user) across every limited route, so calls between the modules used up
        // sign-in attempts, and check-ins used up the limit for processing missed bookings.
        // The web-services limit also counts each web service on its own: every module calls from the same
        // address, so one shared counter would let a busy service (such as the scheduler's no-show calls)
        // block calls to all the others.
        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(8)->by((string) $request->ip()));
        RateLimiter::for('web-services', static fn (Request $request): Limit => Limit::perMinute(60)
            ->by(($request->route()?->getName() ?? $request->path()).'|'.$request->ip()));
        RateLimiter::for('booking-timeline', static fn (Request $request): Limit => Limit::perMinute(60)->by(self::requester($request)));
        RateLimiter::for('check-in', static fn (Request $request): Limit => Limit::perMinute(30)->by(self::requester($request)));
        RateLimiter::for('process-missed', static fn (Request $request): Limit => Limit::perMinute(5)->by(self::requester($request)));
    }

    /** The signed-in user, or the IP address when nobody is signed in. */
    private static function requester(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        return $userId === null ? 'ip:'.$request->ip() : 'user:'.$userId;
    }
}
