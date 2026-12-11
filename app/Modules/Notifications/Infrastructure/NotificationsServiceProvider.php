<?php

namespace App\Modules\Notifications\Infrastructure;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Domain\NotificationGatewayNotConfigured;
use App\Modules\Notifications\Infrastructure\Fake\FakeDiscordGateway;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the notification gateway. Phase 1 has no real Discord client: the
 * fake is used while `sift.fakes.discord` is on (the default in local and
 * testing), and resolving the gateway with the fake off fails loudly instead
 * of falling back silently or reaching a network.
 */
final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeDiscordGateway::class);

        $this->app->singleton(
            NotificationGateway::class,
            fn (Application $app): NotificationGateway => config()->boolean('sift.fakes.discord')
                ? $app->make(FakeDiscordGateway::class)
                : throw NotificationGatewayNotConfigured::fakeDisabledAndNoRealGateway(),
        );
    }
}
