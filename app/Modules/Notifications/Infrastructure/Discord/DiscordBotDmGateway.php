<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\DeliveryFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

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
            $response = Http::timeout($timeout)
                ->withHeaders(['Authorization' => 'Bot '.$this->botToken])
                ->acceptJson()
                ->asJson()
                ->post($apiBase.'/channels/'.$this->dmChannelId.'/messages', $this->formatter->format($message));
        } catch (ConnectionException) {
            throw new DeliveryFailed('Network error while sending Discord DM.', retryable: true);
        }

        if (! $response->successful()) {
            $failure = $this->classifier->fromResponse($response, [$this->botToken]);

            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        $decoded = $response->json();
        $messageId = is_array($decoded) && isset($decoded['id']) && is_string($decoded['id']) && $decoded['id'] !== ''
            ? $decoded['id']
            : 'discord-dm-'.$response->status();

        $this->sentMessageIds[$message->idempotencyKey] = $messageId;

        return new DeliveryReceipt($messageId);
    }

    private function openDmChannel(string $apiBase, int $timeout): string
    {
        try {
            $response = Http::timeout($timeout)
                ->withHeaders(['Authorization' => 'Bot '.$this->botToken])
                ->acceptJson()
                ->asJson()
                ->post($apiBase.'/users/@me/channels', [
                    'recipient_id' => $this->discordUserId,
                ]);
        } catch (ConnectionException) {
            throw new DeliveryFailed('Network error while opening Discord DM channel.', retryable: true);
        }

        if (! $response->successful()) {
            $failure = $this->classifier->fromResponse($response, [$this->botToken]);

            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        $decoded = $response->json();
        $channelId = is_array($decoded) ? ($decoded['id'] ?? null) : null;

        if (! is_string($channelId) || trim($channelId) === '') {
            throw new DeliveryFailed('Discord DM channel response lacked an identifier.', retryable: false);
        }

        return $channelId;
    }
}
