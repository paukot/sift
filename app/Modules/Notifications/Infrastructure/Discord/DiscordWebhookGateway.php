<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\DeliveryFailed;
use App\Modules\Notifications\Domain\DiscordWebhookUrl;

/**
 * Webhook NotificationGateway adapter satisfying the NotificationGateway contract.
 */
final class DiscordWebhookGateway implements NotificationGateway
{
    /** @var array<string, string> */
    private array $sentMessageIds = [];

    public function __construct(
        private readonly string $webhookUrl,
        private readonly DiscordHttpClient $client,
        private readonly DiscordPayloadFormatter $formatter,
        private readonly DiscordErrorClassifier $classifier,
    ) {}

    public function send(NotificationMessage $message): DeliveryReceipt
    {
        if (isset($this->sentMessageIds[$message->idempotencyKey])) {
            return new DeliveryReceipt($this->sentMessageIds[$message->idempotencyKey], duplicate: true);
        }

        if (! DiscordWebhookUrl::isValid($this->webhookUrl)) {
            throw new DeliveryFailed('Discord webhook URL is invalid.', retryable: false);
        }

        $timeout = max(1, config()->integer('sift.discord.timeout_seconds', 10));

        try {
            $response = $this->client->postJson(
                url: DiscordWebhookUrl::withWaitQuery($this->webhookUrl),
                jsonPayload: $this->formatter->format($message),
                timeoutSeconds: $timeout,
                explicitSecrets: [$this->webhookUrl],
            );
        } catch (ChannelDeliveryFailed $failure) {
            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        if (! $response->successful) {
            $failure = $this->classifier->fromResponse($response, [$this->webhookUrl]);

            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        $messageId = isset($response->body['id']) && is_string($response->body['id']) && $response->body['id'] !== ''
            ? $response->body['id']
            : 'discord-webhook-'.$response->status;

        $this->sentMessageIds[$message->idempotencyKey] = $messageId;

        return new DeliveryReceipt($messageId);
    }
}
