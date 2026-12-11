<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Horizon is an operations tool for the single owner. Unlike the package
 * default, the gate also applies in the local environment, so a guest never
 * reaches the dashboard.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Configure the Horizon authorization services.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(static fn ($request): bool => Gate::check('viewHorizon', [$request->user()]));
    }

    /**
     * Only the configured owner may view Horizon.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', static function (?User $user = null): bool {
            $ownerEmail = strtolower((string) config('sift.owner.email'));

            return $user !== null
                && $ownerEmail !== ''
                && strtolower($user->email) === $ownerEmail;
        });
    }
}
