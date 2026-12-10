<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->uncompromised()
            : Password::min(8));

        // Pool changes redirect a miner's hashrate, so they are the most sensitive write
        // in the app: 10 per minute per user, plus a per-IP ceiling for shared/abused IPs.
        RateLimiter::for('pool-updates', fn (Request $request) => [
            Limit::perMinute(10)->by('pool-user:'.$request->user()?->getAuthIdentifier()),
            Limit::perMinute(30)->by('pool-ip:'.$request->ip()),
        ]);

        RateLimiter::for('miner-writes', fn (Request $request) => Limit::perMinute(20)->by('miner-user:'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('avatar-uploads', fn (Request $request) => Limit::perMinute(5)->by('avatar-user:'.$request->user()?->getAuthIdentifier()));
    }
}
