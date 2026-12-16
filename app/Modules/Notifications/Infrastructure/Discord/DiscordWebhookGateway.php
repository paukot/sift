<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\DeliveryFailed;
use App\Modules\Notifications\Domain\DiscordWebhookUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Webhook NotificationGateway adapter satisfying the NotificationGateway contract.
 */
final class DiscordWebhookGateway implements NotificationGateway
{
    /** @var array<string, string> */
    private array $sentMessageIds = [];

    public function __construct(
        private readonly string $webhookUrl,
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
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->post(DiscordWebhookUrl::withWaitQuery($this->webhookUrl), $this->formatter->format($message));
        } catch (ConnectionException) {
            throw new DeliveryFailed('Network error while connecting to Discord webhook.', retryable: true);
        }

        if (! $response->successful()) {
            $failure = $this->classifier->fromResponse($response, [$this->webhookUrl]);

            throw new DeliveryFailed($failure->getMessage(), $failure->retryable, $failure->retryAfterSeconds);
        }

        $decoded = $response->json();
        $messageId = is_array($decoded) && isset($decoded['id']) && is_string($decoded['id']) && $decoded['id'] !== ''
            ? $decoded['id']
            : 'discord-webhook-'.$response->status();

        $this->sentMessageIds[$message->idempotencyKey] = $messageId;

        return new DeliveryReceipt($messageId);
    }
}
