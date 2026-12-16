<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        // A relation that is not eager loaded throws outside production, so an N+1 query fails loudly in
        // development and tests instead of slowing a page down quietly.
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->configureAuthorization();
        $this->configureRateLimiting();
    }

    /**
     * Every active account uses Sift for its own search; only the owner
     * operates the sources, listings, duplicates and global settings (ADR 0012).
     */
    private function configureAuthorization(): void
    {
        Gate::define('use-sift', static fn (User $user): bool => ! $user->trashed());
        Gate::define('operate-sources', static fn (User $user): bool => $user->isOwner());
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
