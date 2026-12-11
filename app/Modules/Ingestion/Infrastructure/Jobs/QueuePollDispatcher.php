<?php

namespace App\Modules\Ingestion\Infrastructure\Jobs;

use App\Modules\Ingestion\Application\Contracts\PollDispatcher;
use App\Modules\Ingestion\Application\Data\PollRequest;

final class QueuePollDispatcher implements PollDispatcher
{
    public function dispatch(PollRequest $request): void
    {
        PollSource::dispatch($request->sourceCode, $request->slot->value, $request->correlationId->value);
    }

    public function dispatchNow(PollRequest $request): void
    {
        PollSource::dispatchSync($request->sourceCode, $request->slot->value, $request->correlationId->value);
    }
}
