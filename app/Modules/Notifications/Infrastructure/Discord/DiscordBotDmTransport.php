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

/**
 * Delivers direct messages through the configured Discord Bot token and DM channel API (docs/07, section 6).
 */
final readonly class DiscordBotDmTransport implements ChannelDeliveryTransport
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private DiscordHttpClient $client,
        private DiscordPayloadFormatter $formatter,
        private DiscordErrorClassifier $classifier,
    ) {}

    public function deliver(NotificationChannelRecord $channel, NotificationMessage $message): DeliveryResult
    {
        $botToken = config('sift.discord.bot_token');
        if (! is_string($botToken) || trim($botToken) === '') {
            throw new ChannelDeliveryFailed(
                message: 'Discord bot token is not configured.',
                errorCode: DeliveryErrorCode::InvalidCredentials,
                retryable: false,
            );
        }

        if ($channel->discordUserId === null || trim($channel->discordUserId) === '') {
            throw new ChannelDeliveryFailed(
                message: 'Discord user ID is missing for DM delivery.',
                errorCode: DeliveryErrorCode::InvalidRecipient,
                retryable: false,
            );
        }

        $apiBase = rtrim((string) config('sift.discord.api_base', 'https://discord.com/api/v10'), '/');
        $timeout = max(1, config()->integer('sift.discord.timeout_seconds', 10));

        $dmChannelId = $channel->discordDmChannelId;
        if ($dmChannelId === null || trim($dmChannelId) === '') {
            $dmChannelId = $this->openDmChannel($apiBase, $timeout, $botToken, $channel->discordUserId);
            $this->channels->saveDiscordDmChannelId($channel->id, $dmChannelId);
        }

        $response = $this->client->postJson(
            url: $apiBase.'/channels/'.$dmChannelId.'/messages',
            jsonPayload: $this->formatter->format($message),
            headers: ['Authorization' => 'Bot '.$botToken],
            timeoutSeconds: $timeout,
            explicitSecrets: [$botToken],
        );

        if (! $response->successful) {
            throw $this->classifier->fromResponse($response, [$botToken]);
        }

        $messageId = isset($response->body['id']) && is_string($response->body['id']) && $response->body['id'] !== ''
            ? $response->body['id']
            : 'discord-dm-'.$response->status;

        return new DeliveryResult(
            receipt: new DeliveryReceipt($messageId),
            httpStatus: $response->status,
            responseMetadata: [
                'http_status' => $response->status,
                'transport' => 'bot_dm',
            ],
        );
    }

    private function openDmChannel(string $apiBase, int $timeout, string $botToken, string $discordUserId): string
    {
        $response = $this->client->postJson(
            url: $apiBase.'/users/@me/channels',
            jsonPayload: ['recipient_id' => $discordUserId],
            headers: ['Authorization' => 'Bot '.$botToken],
            timeoutSeconds: $timeout,
            explicitSecrets: [$botToken],
        );

        if (! $response->successful) {
            throw $this->classifier->fromResponse($response, [$botToken]);
        }

        $dmChannelId = $response->body['id'] ?? null;

        if (! is_string($dmChannelId) || trim($dmChannelId) === '') {
            throw new ChannelDeliveryFailed(
                message: 'Discord DM channel response lacked a channel identifier.',
                errorCode: DeliveryErrorCode::InvalidRecipient,
                retryable: false,
                httpStatus: $response->status,
                explicitSecrets: [$botToken],
            );
        }

        return $dmChannelId;
    }
}
