<?php

namespace App\Modules\Notifications\Infrastructure\Jobs;

use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;

final class QueueNotificationJobDispatcher implements NotificationJobDispatcher
{
    public function dispatch(string $outboxId): void
    {
        DeliverNotificationJob::dispatch($outboxId)->afterCommit();
    }
}
