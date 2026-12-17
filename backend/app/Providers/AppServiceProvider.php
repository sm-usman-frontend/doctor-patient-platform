<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    /**
     * Hifazati rate limits. Login/forgot par email + IP dono ginay jate
     * hain taake ek account par bar bar koshish bhi ruke aur ek IP se
     * kai accounts par hamla bhi mehdood rahe.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login-email:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by('register-email:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(10)->by('register-ip:'.$request->ip()),
        ]);

        RateLimiter::for('forgot-password', fn (Request $request) => [
            Limit::perMinute(3)->by('forgot-email:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(10)->by('forgot-ip:'.$request->ip()),
        ]);

        RateLimiter::for('password-action', fn (Request $request) => Limit::perMinute(5)
            ->by('password-action:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)
            ->by('search:'.$request->ip()));
        RateLimiter::for('suggestions', fn (Request $request) => Limit::perMinute(120)
            ->by('suggestions:'.$request->ip()));
        RateLimiter::for('reviews', fn (Request $request) => Limit::perMinute(10)
            ->by('reviews:'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('appointments', fn (Request $request) => Limit::perMinute(10)
            ->by('appointments:'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('resubscription', fn (Request $request) => Limit::perMinute(5)
            ->by('resubscription:'.($request->user()?->id ?: $request->ip())));
    }
}
