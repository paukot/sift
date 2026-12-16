<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\SourceHealthTrigger;

/**
 * Enqueues sustained source-health warning notifications when a circuit opens.
 */
interface SourceHealthNotificationEnqueuer
{
    public function enqueueCircuitOpened(SourceHealthTrigger $trigger): int;
}
