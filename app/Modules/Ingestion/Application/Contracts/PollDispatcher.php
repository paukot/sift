<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\PollRequest;

/**
 * Hands a poll request to the `poll` queue, or runs it inline for the
 * owner's `--now` command. Implemented by the queue job in Infrastructure.
 */
interface PollDispatcher
{
    public function dispatch(PollRequest $request): void;

    /**
     * Run the poll in this process, through the same job pipeline, without a worker.
     */
    public function dispatchNow(PollRequest $request): void;
}
