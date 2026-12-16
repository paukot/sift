<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Shared\Clock\Clock;

/**
 * Settles deliveries whose worker died mid-send. Whether the message reached
 * Discord is unknown, so it is never sent again on its own: it becomes a
 * failure the owner can see and retry, which keeps "no duplicate alert"
 * (docs/12, section 6).
 */
final readonly class RecoverInterruptedDeliveries
{
    public function __construct(
        private NotificationOutboxRepository $outbox,
        private Clock $clock,
    ) {}

    public function __invoke(int $afterMinutes): int
    {
        $stuck = $this->outbox->stuckSendingIds($this->clock->now()->toDateTimeImmutable()->modify('-'.$afterMinutes.' minutes'));

        foreach ($stuck as $outboxId) {
            $item = $this->outbox->find($outboxId);

            if ($item === null) {
                continue;
            }

            $this->outbox->markPermanentFailure(
                $outboxId,
                $item->attempts + 1,
                DeliveryErrorCode::DeliveryInterrupted,
                'The worker stopped while sending. Check Discord before retrying: the message may have arrived.',
            );
        }

        return count($stuck);
    }
}
