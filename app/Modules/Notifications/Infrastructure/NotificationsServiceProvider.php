<?php

namespace App\Modules\Notifications\Infrastructure;

use App\Modules\Notifications\Application\BuildNotificationDigests;
use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Contracts\DigestCandidateReader;
use App\Modules\Notifications\Application\Contracts\MatchNotificationEnqueuer;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Contracts\SourceHealthNotificationEnqueuer;
use App\Modules\Notifications\Application\EnqueueMatchNotifications;
use App\Modules\Notifications\Application\EnqueueSourceHealthNotifications;
use App\Modules\Notifications\Domain\NotificationGatewayNotConfigured;
use App\Modules\Notifications\Infrastructure\Discord\DiscordChannelTransportRouter;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use App\Modules\Notifications\Infrastructure\Fake\FakeDiscordGateway;
use App\Modules\Notifications\Infrastructure\Jobs\QueueNotificationJobDispatcher;
use App\Modules\Notifications\Infrastructure\Persistence\DatabaseDigestCandidateReader;
use App\Modules\Notifications\Infrastructure\Persistence\EloquentNotificationChannelRepository;
use App\Modules\Notifications\Infrastructure\Persistence\EloquentNotificationOutboxRepository;
use App\Modules\Notifications\Infrastructure\Persistence\EloquentNotificationRuleRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the notification gateways, delivery transports, enqueuers, and persistence repositories.
 */
final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationChannelRepository::class, EloquentNotificationChannelRepository::class);
        $this->app->bind(NotificationRuleRepository::class, EloquentNotificationRuleRepository::class);
        $this->app->bind(NotificationOutboxRepository::class, EloquentNotificationOutboxRepository::class);
        $this->app->bind(DigestCandidateReader::class, DatabaseDigestCandidateReader::class);
        $this->app->bind(NotificationJobDispatcher::class, QueueNotificationJobDispatcher::class);
        $this->app->bind(MatchNotificationEnqueuer::class, EnqueueMatchNotifications::class);
        $this->app->bind(SourceHealthNotificationEnqueuer::class, EnqueueSourceHealthNotifications::class);
        $this->app->bind(BuildNotificationDigests::class);

        $this->app->singleton(FakeDiscordGateway::class);
        $this->app->singleton(FakeChannelDeliveryTransport::class);

        $this->app->bind(
            ChannelDeliveryTransport::class,
            fn (Application $app): ChannelDeliveryTransport => config()->boolean('sift.fakes.discord')
                ? $app->make(FakeChannelDeliveryTransport::class)
                : $app->make(DiscordChannelTransportRouter::class),
        );

        $this->app->singleton(
            NotificationGateway::class,
            fn (Application $app): NotificationGateway => config()->boolean('sift.fakes.discord')
                ? $app->make(FakeDiscordGateway::class)
                : throw NotificationGatewayNotConfigured::fakeDisabledAndNoRealGateway(),
        );
    }
}
