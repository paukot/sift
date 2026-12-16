<?php

namespace App\Modules\Summaries\Infrastructure\Jobs;

use App\Modules\Summaries\Application\Contracts\SummaryJobDispatcher;

final class QueueSummaryJobDispatcher implements SummaryJobDispatcher
{
    public function dispatch(string $jobId): void
    {
        GenerateSummaryJob::dispatch($jobId);
    }
}
