<?php

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Application\Contracts\FactBuildDispatcher;

/**
 * Queues every day that can still change or has never been built, one job per
 * day, so a long backfill never holds a worker for long.
 */
final readonly class QueueDueDays
{
    public function __construct(
        private BuildDailyFacts $facts,
        private FactBuildDispatcher $dispatcher,
    ) {}

    public function __invoke(): int
    {
        $days = $this->facts->dueDays();

        foreach ($days as $day) {
            $this->dispatcher->dispatch($day);
        }

        return count($days);
    }
}
