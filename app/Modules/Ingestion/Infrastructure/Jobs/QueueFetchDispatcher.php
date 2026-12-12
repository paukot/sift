<?php

namespace App\Modules\Ingestion\Infrastructure\Jobs;

use App\Modules\Ingestion\Application\Contracts\FetchDispatcher;
use App\Modules\Ingestion\Application\Data\FetchRequest;

final class QueueFetchDispatcher implements FetchDispatcher
{
    public function dispatch(FetchRequest $request, int $delaySeconds = 0): void
    {
        $pending = FetchListing::dispatch($request->taskId, $request->runId, $request->correlationId);

        if ($delaySeconds > 0) {
            $pending->delay($delaySeconds);
        }
    }
}
