<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\AllChannelsTestResult;

/**
 * Sends a test notification to each of the user's enabled, verified channels,
 * to show whether the Discord integration works as configured.
 */
final readonly class SendTestToAllChannels
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private SendTestNotification $sendTest,
    ) {}

    public function __invoke(string $userId, string $notificationsUrl): AllChannelsTestResult
    {
        // The fake transport reports success without contacting Discord, which would prove nothing.
        if (config()->boolean('sift.fakes.discord')) {
            return new AllChannelsTestResult(testMode: true);
        }

        $delivered = [];
        $failed = [];
        $skipped = [];

        foreach ($this->channels->forUser($userId) as $channel) {
            if (! $channel->enabled || ! $channel->isVerified()) {
                $skipped[] = ['name' => $channel->name, 'reason' => $channel->enabled ? 'not verified' : 'disabled'];

                continue;
            }

            $result = ($this->sendTest)($userId, $channel->id, $notificationsUrl);

            if ($result->delivered) {
                $delivered[] = $channel->name;
            } else {
                $failed[] = ['name' => $channel->name, 'reason' => $result->outbox->lastErrorMessage ?? 'Check the channel configuration.'];
            }
        }

        return new AllChannelsTestResult(delivered: $delivered, failed: $failed, skipped: $skipped);
    }
}
