<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The views use Bootstrap 5; without this Laravel renders its Tailwind pager (unstyled, huge arrows).
        Paginator::useBootstrapFive();

        // Public or unauthenticated endpoints are rate-limited per visitor.
        RateLimiter::for('donor-report', fn (Request $request) => Limit::perMinute((int) config('reporting.donor.requests_per_minute', 30))->by($request->ip()));
        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));   // registration and password reset
    }
}
