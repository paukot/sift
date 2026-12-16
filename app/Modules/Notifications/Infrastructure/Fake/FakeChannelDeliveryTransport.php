<?php

namespace App\Modules\Notifications\Infrastructure\Fake;

use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\DeliveryResult;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\DeliveryErrorCode;

/**
 * In-memory channel transport used in local development and tests when `sift.fakes.discord` is true.
 */
final class FakeChannelDeliveryTransport implements ChannelDeliveryTransport
{
    /** @var list<array{channel_id: string, message: NotificationMessage}> */
    private array $delivered = [];

    /** @var array<string, list<ChannelDeliveryFailed>> */
    private array $queuedFailuresByChannel = [];

    /** @var list<ChannelDeliveryFailed> */
    private array $queuedGlobalFailures = [];

    public function deliver(NotificationChannelRecord $channel, NotificationMessage $message): DeliveryResult
    {
        if (isset($this->queuedFailuresByChannel[$channel->id]) && $this->queuedFailuresByChannel[$channel->id] !== []) {
            $failure = array_shift($this->queuedFailuresByChannel[$channel->id]);

            throw $failure;
        }

        if ($this->queuedGlobalFailures !== []) {
            $failure = array_shift($this->queuedGlobalFailures);

            throw $failure;
        }

        $this->delivered[] = [
            'channel_id' => $channel->id,
            'message' => $message,
        ];

        $messageId = 'fake-ch-'.substr(hash('sha256', $channel->id.'|'.$message->idempotencyKey), 0, 16);

        return new DeliveryResult(
            receipt: new DeliveryReceipt($messageId),
            httpStatus: 200,
            responseMetadata: ['transport' => 'fake', 'channel_type' => $channel->type->value],
        );
    }

    public function failNextForChannel(
        string $channelId,
        DeliveryErrorCode $errorCode,
        bool $retryable,
        ?int $retryAfterSeconds = null,
        string $message = 'Simulated channel delivery failure.',
    ): void {
        $this->queuedFailuresByChannel[$channelId][] = new ChannelDeliveryFailed(
            message: $message,
            errorCode: $errorCode,
            retryable: $retryable,
            retryAfterSeconds: $retryAfterSeconds,
            httpStatus: $retryable ? 429 : 403,
        );
    }

    public function failNextGlobal(ChannelDeliveryFailed $failure): void
    {
        $this->queuedGlobalFailures[] = $failure;
    }

    /**
     * @return list<NotificationMessage>
     */
    public function deliveredForChannel(string $channelId): array
    {
        $matches = array_filter(
            $this->delivered,
            static fn (array $entry): bool => $entry['channel_id'] === $channelId,
        );

        return array_values(array_map(
            static fn (array $entry): NotificationMessage => $entry['message'],
            $matches,
        ));
    }

    /**
     * @return list<array{channel_id: string, message: NotificationMessage}>
     */
    public function allDelivered(): array
    {
        return $this->delivered;
    }
}
