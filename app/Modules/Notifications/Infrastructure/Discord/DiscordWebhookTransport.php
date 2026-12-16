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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Posts formatted notifications to a private Discord channel webhook (`?wait=true`).
 */
final readonly class DiscordWebhookTransport implements ChannelDeliveryTransport
{
    public function __construct(
        private NotificationChannelRepository $channels,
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

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post(DiscordWebhookUrl::withWaitQuery($webhookUrl), $this->formatter->format($message));
        } catch (ConnectionException $exception) {
            throw new ChannelDeliveryFailed(
                message: 'Network error while connecting to Discord webhook: '.$exception->getMessage(),
                errorCode: DeliveryErrorCode::NetworkError,
                retryable: true,
                explicitSecrets: [$webhookUrl],
            );
        }

        if (! $response->successful()) {
            throw $this->classifier->fromResponse($response, [$webhookUrl]);
        }

        $decoded = $response->json();
        $messageId = is_array($decoded) && isset($decoded['id']) && is_string($decoded['id']) && $decoded['id'] !== ''
            ? $decoded['id']
            : 'discord-webhook-'.$response->status();

        return new DeliveryResult(
            receipt: new DeliveryReceipt($messageId),
            httpStatus: $response->status(),
            responseMetadata: [
                'http_status' => $response->status(),
                'transport' => 'webhook',
            ],
        );
    }
}
