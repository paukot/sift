<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        $this->configureRateLimiting();
    }

    /**
     * Register the named rate limiters.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');
            $key = Str::transliterate(Str::lower(is_string($email) ? $email : '').'|'.$request->ip());

            return (new Limit(
                $key,
                config()->integer('sift.login.max_attempts'),
                config()->integer('sift.login.decay_seconds'),
            ))->response(function (Request $request, array $headers) {
                $seconds = (int) ($headers['Retry-After'] ?? config()->integer('sift.login.decay_seconds'));

                return back()
                    ->withErrors(['email' => trans('auth.throttle', [
                        'seconds' => $seconds,
                        'minutes' => (int) ceil($seconds / 60),
                    ])])
                    ->withHeaders($headers);
            });
        });
    }
}
