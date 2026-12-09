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
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));
            $ip = $request->ip() ?: 'unknown';

            return [
                Limit::perMinute(5)->by("login:{$ip}:{$email}"),
                Limit::perMinute(30)->by("login-ip:{$ip}"),
            ];
        });

        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by('register-minute:'.($request->ip() ?: 'unknown')),
            Limit::perHour(30)->by('register-hour:'.($request->ip() ?: 'unknown')),
        ]);

        RateLimiter::for('api-read', fn (Request $request) =>
            Limit::perMinute(120)->by('read:user:'.$request->user()->id)
        );

        RateLimiter::for('api-write', fn (Request $request) =>
            Limit::perMinute(60)->by('write:user:'.$request->user()->id)
        );

        RateLimiter::for('api-complete', fn (Request $request) =>
            Limit::perMinute(30)->by('complete:user:'.$request->user()->id)
        );

        RateLimiter::for('api-delete-execution', fn (Request $request) =>
            Limit::perMinute(20)->by('delete-execution:user:'.$request->user()->id)
        );
    }
}
