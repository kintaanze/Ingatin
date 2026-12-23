<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        RateLimiter::for('device-activation', function (Request $request): Limit {
            return Limit::perMinute(5)->by('device-activation:'.$request->ip());
        });

        RateLimiter::for('device-api', function (Request $request): array {
            $identifier = $request->header('X-Device-Identifier', 'unknown');

            return [
                Limit::perMinute(120)->by('device:'.$identifier),
                Limit::perMinute(300)->by('device-ip:'.$request->ip()),
            ];
        });
    }
}
