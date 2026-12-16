<?php

namespace App\Modules\Analytics\Infrastructure\Jobs;

use App\Modules\Analytics\Application\Contracts\FactBuildDispatcher;

final class QueueFactBuildDispatcher implements FactBuildDispatcher
{
    public function dispatch(string $date): void
    {
        BuildDailyFactsJob::dispatch($date);
    }
}
