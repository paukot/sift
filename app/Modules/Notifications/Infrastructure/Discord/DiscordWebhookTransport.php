<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\DeliveryResult;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\DiscordWebhookUrl;

/**
 * Posts formatted notifications to a private Discord channel webhook (`?wait=true`).
 */
final readonly class DiscordWebhookTransport implements ChannelDeliveryTransport
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private DiscordHttpClient $client,
        private DiscordPayloadFormatter $formatter,
        private DiscordErrorClassifier $classifier,
    ) {}

    public function deliver(NotificationChannelRecord $channel, NotificationMessage $message): DeliveryResult
    {
        $webhookUrl = $this->channels->decryptSecret($channel->id);

        if ($webhookUrl === null || ! DiscordWebhookUrl::isValid($webhookUrl)) {
            throw new ChannelDeliveryFailed(
                message: 'Discord webhook URL is missing or invalid.',
                errorCode: DeliveryErrorCode::WebhookNotFound,
                retryable: false,
            );
        }

        $timeout = max(1, config()->integer('sift.discord.timeout_seconds', 10));
        $response = $this->client->postJson(
            url: DiscordWebhookUrl::withWaitQuery($webhookUrl),
            jsonPayload: $this->formatter->format($message),
            timeoutSeconds: $timeout,
            explicitSecrets: [$webhookUrl],
        );

        if (! $response->successful) {
            throw $this->classifier->fromResponse($response, [$webhookUrl]);
        }

        $messageId = isset($response->body['id']) && is_string($response->body['id']) && $response->body['id'] !== ''
            ? $response->body['id']
            : 'discord-webhook-'.$response->status;

        return new DeliveryResult(
            receipt: new DeliveryReceipt($messageId),
            httpStatus: $response->status,
            responseMetadata: [
                'http_status' => $response->status,
                'transport' => 'webhook',
            ],
        );
    }
}
