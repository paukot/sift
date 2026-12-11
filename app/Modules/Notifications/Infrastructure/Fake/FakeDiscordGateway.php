<?php

namespace App\Modules\Notifications\Infrastructure\Fake;

use App\Modules\Notifications\Application\Contracts\NotificationGateway;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\DeliveryFailed;

/**
 * Stand-in for Discord in local development and tests. Messages are kept in
 * memory only: nothing is sent, no token or webhook URL exists. It follows the
 * gateway contract: one delivery per idempotency key. Tests can make the next
 * sends fail as a rate limit, an outage or a permanent rejection.
 */
final class FakeDiscordGateway implements NotificationGateway
{
    /** @var array<string, NotificationMessage> */
    private array $delivered = [];

    private int $failuresLeft = 0;

    private bool $failureIsRetryable = true;

    private ?int $failureRetryAfterSeconds = null;

    public function send(NotificationMessage $message): DeliveryReceipt
    {
        $receiptId = 'fake-discord-'.substr(hash('sha256', $message->idempotencyKey), 0, 16);

        if (isset($this->delivered[$message->idempotencyKey])) {
            return new DeliveryReceipt($receiptId, duplicate: true);
        }

        if ($this->failuresLeft > 0) {
            $this->failuresLeft--;

            throw new DeliveryFailed(
                $this->failureIsRetryable ? 'The fake Discord gateway is set to fail temporarily.' : 'The fake Discord gateway is set to reject permanently.',
                $this->failureIsRetryable,
                $this->failureRetryAfterSeconds,
            );
        }

        $this->delivered[$message->idempotencyKey] = $message;

        return new DeliveryReceipt($receiptId);
    }

    /**
     * Make the next sends throw DeliveryFailed.
     */
    public function failNextSends(int $count, bool $retryable = true, ?int $retryAfterSeconds = null): void
    {
        $this->failuresLeft = max(0, $count);
        $this->failureIsRetryable = $retryable;
        $this->failureRetryAfterSeconds = $retryAfterSeconds;
    }

    /**
     * The delivered messages in order, one per idempotency key.
     *
     * @return list<NotificationMessage>
     */
    public function delivered(): array
    {
        return array_values($this->delivered);
    }
}
