<?php

namespace App\Modules\Notifications\Infrastructure;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Domain\NotificationGatewayNotConfigured;
use App\Modules\Notifications\Infrastructure\Fake\FakeDiscordGateway;
use App\Modules\Notifications\Infrastructure\Persistence\EloquentNotificationChannelRepository;
use App\Modules\Notifications\Infrastructure\Persistence\EloquentNotificationOutboxRepository;
use App\Modules\Notifications\Infrastructure\Persistence\EloquentNotificationRuleRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the notification gateway and persistence repositories.
 */
final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationChannelRepository::class, EloquentNotificationChannelRepository::class);
        $this->app->bind(NotificationRuleRepository::class, EloquentNotificationRuleRepository::class);
        $this->app->bind(NotificationOutboxRepository::class, EloquentNotificationOutboxRepository::class);

        $this->app->singleton(FakeDiscordGateway::class);

        $this->app->singleton(
            NotificationGateway::class,
            fn (Application $app): NotificationGateway => config()->boolean('sift.fakes.discord')
                ? $app->make(FakeDiscordGateway::class)
                : throw NotificationGatewayNotConfigured::fakeDisabledAndNoRealGateway(),
        );
    }
}
