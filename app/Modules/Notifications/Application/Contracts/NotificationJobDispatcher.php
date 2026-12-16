<?php

namespace App\Modules\Notifications\Application\Contracts;

/**
 * Dispatches queued delivery jobs for persisted outbox items (carrying only the outbox UUID).
 */
interface NotificationJobDispatcher
{
    public function dispatch(string $outboxId): void;
}
