<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\SourceHealthTrigger;

/**
 * Enqueues source-health notifications: one warning when a source is paused
 * for a sustained failure and one notice when it works again.
 */
interface SourceHealthNotificationEnqueuer
{
    public function enqueueCircuitOpened(SourceHealthTrigger $trigger): int;

    public function enqueueRecovered(string $sourceCode): int;
}
