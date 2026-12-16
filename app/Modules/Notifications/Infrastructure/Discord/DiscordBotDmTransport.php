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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Delivers direct messages through the configured Discord Bot token and DM channel API (docs/07, section 6).
 */
final readonly class DiscordBotDmTransport implements ChannelDeliveryTransport
{
    public function __construct(
        private NotificationChannelRepository $channels,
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

        try {
            $response = Http::timeout($timeout)
                ->withHeaders(['Authorization' => 'Bot '.$botToken])
                ->acceptJson()
                ->asJson()
                ->post($apiBase.'/channels/'.$dmChannelId.'/messages', $this->formatter->format($message));
        } catch (ConnectionException $exception) {
            throw new ChannelDeliveryFailed(
                message: 'Network error while sending Discord DM: '.$exception->getMessage(),
                errorCode: DeliveryErrorCode::NetworkError,
                retryable: true,
                explicitSecrets: [$botToken],
            );
        }

        if (! $response->successful()) {
            throw $this->classifier->fromResponse($response, [$botToken]);
        }

        $decoded = $response->json();
        $messageId = is_array($decoded) && isset($decoded['id']) && is_string($decoded['id']) && $decoded['id'] !== ''
            ? $decoded['id']
            : 'discord-dm-'.$response->status();

        return new DeliveryResult(
            receipt: new DeliveryReceipt($messageId),
            httpStatus: $response->status(),
            responseMetadata: [
                'http_status' => $response->status(),
                'transport' => 'bot_dm',
            ],
        );
    }

    private function openDmChannel(string $apiBase, int $timeout, string $botToken, string $discordUserId): string
    {
        try {
            $response = Http::timeout($timeout)
                ->withHeaders(['Authorization' => 'Bot '.$botToken])
                ->acceptJson()
                ->asJson()
                ->post($apiBase.'/users/@me/channels', [
                    'recipient_id' => $discordUserId,
                ]);
        } catch (ConnectionException $exception) {
            throw new ChannelDeliveryFailed(
                message: 'Network error while opening Discord DM channel: '.$exception->getMessage(),
                errorCode: DeliveryErrorCode::NetworkError,
                retryable: true,
                explicitSecrets: [$botToken],
            );
        }

        if (! $response->successful()) {
            throw $this->classifier->fromResponse($response, [$botToken]);
        }

        $decoded = $response->json();
        $dmChannelId = is_array($decoded) ? ($decoded['id'] ?? null) : null;

        if (! is_string($dmChannelId) || trim($dmChannelId) === '') {
            throw new ChannelDeliveryFailed(
                message: 'Discord DM channel response lacked a channel identifier.',
                errorCode: DeliveryErrorCode::InvalidRecipient,
                retryable: false,
                httpStatus: $response->status(),
                explicitSecrets: [$botToken],
            );
        }

        return $dmChannelId;
    }
}
