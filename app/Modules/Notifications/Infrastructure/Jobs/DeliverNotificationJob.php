<?php

namespace App\Modules\Notifications\Infrastructure\Jobs;

use App\Modules\Notifications\Application\DeliverOutboxItem;
use App\Shared\Queue\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Queued worker job for delivering one transactional outbox row (docs/07, section 7).
 * Queue payloads carry only the outbox UUID — never raw listing text, notes, or secrets.
 */
final class DeliverNotificationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $outboxId)
    {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(DeliverOutboxItem $deliverer): void
    {
        $deliverer->deliver($this->outboxId);
    }
}
