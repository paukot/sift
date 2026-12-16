<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\DeliveryFailed;

/**
 * Discord Bot DM NotificationGateway adapter satisfying the NotificationGateway contract.
 */
final class DiscordBotDmGateway implements NotificationGateway
{
    /** @var array<string, string> */
    private array $sentMessageIds = [];

    private ?string $dmChannelId = null;

    public function __construct(
        private readonly string $botToken,
        private readonly string $discordUserId,
        private readonly DiscordHttpClient $client,
        private readonly DiscordPayloadFormatter $formatter,
        private readonly DiscordErrorClassifier $classifier,
    ) {}

    public function send(NotificationMessage $message): DeliveryReceipt
    {
        if (isset($this->sentMessageIds[$message->idempotencyKey])) {
            return new DeliveryReceipt($this->sentMessageIds[$message->idempotencyKey], duplicate: true);
        }

        $apiBase = rtrim((string) config('sift.discord.api_base', 'https://discord.com/api/v10'), '/');
        $timeout = max(1, config()->integer('sift.discord.timeout_seconds', 10));

        if ($this->dmChannelId === null) {
            $this->dmChannelId = $this->openDmChannel($apiBase, $timeout);
        }

        try {
            $response = $this->client->postJson(
                url: $apiBase.'/channels/'.$this->dmChannelId.'/messages',
                jsonPayload: $this->formatter->format($message),
                headers: ['Authorization' => 'Bot '.$this->botToken],
                timeoutSeconds: $timeout,
                explicitSecrets: [$this->botToken],
            );
        } catch (ChannelDeliveryFailed $failure) {
            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        if (! $response->successful) {
            $failure = $this->classifier->fromResponse($response, [$this->botToken]);

            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        $messageId = isset($response->body['id']) && is_string($response->body['id']) && $response->body['id'] !== ''
            ? $response->body['id']
            : 'discord-dm-'.$response->status;

        $this->sentMessageIds[$message->idempotencyKey] = $messageId;

        return new DeliveryReceipt($messageId);
    }

    private function openDmChannel(string $apiBase, int $timeout): string
    {
        try {
            $response = $this->client->postJson(
                url: $apiBase.'/users/@me/channels',
                jsonPayload: ['recipient_id' => $this->discordUserId],
                headers: ['Authorization' => 'Bot '.$this->botToken],
                timeoutSeconds: $timeout,
                explicitSecrets: [$this->botToken],
            );
        } catch (ChannelDeliveryFailed $failure) {
            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        if (! $response->successful) {
            $failure = $this->classifier->fromResponse($response, [$this->botToken]);

            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        $channelId = $response->body['id'] ?? null;

        if (! is_string($channelId) || trim($channelId) === '') {
            throw new DeliveryFailed('Discord DM channel response lacked an identifier.', retryable: false);
        }

        return $channelId;
    }
}
