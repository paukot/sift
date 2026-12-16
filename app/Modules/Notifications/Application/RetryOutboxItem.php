<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Data\OutboxItemRecord;

/**
 * Resets a failed or deferred outbox entry to PENDING and dispatches delivery.
 */
final readonly class RetryOutboxItem
{
    public function __construct(
        private NotificationOutboxRepository $outbox,
        private NotificationJobDispatcher $dispatcher,
    ) {}

    public function __invoke(string $userId, string $outboxId): OutboxItemRecord
    {
        $item = $this->outbox->resetForRetry($userId, $outboxId);
        if ($item === null) {
            throw OutboxItemNotFound::withId($outboxId);
        }

        $this->dispatcher->dispatch($item->id);

        return $item;
    }
}
