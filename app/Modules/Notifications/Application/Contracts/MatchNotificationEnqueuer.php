<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\MatchNotificationTrigger;

/**
 * Enqueues deterministic cluster-level match notifications inside the matching DB transaction.
 */
interface MatchNotificationEnqueuer
{
    public function enqueueForMatch(MatchNotificationTrigger $trigger): int;
}
