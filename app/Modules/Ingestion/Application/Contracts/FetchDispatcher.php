<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\FetchRequest;

/**
 * Hands one fetch request to the `fetch` queue. Implemented by the queue job
 * in Infrastructure. The delay only spaces jobs apart; the task's own
 * not-before time and the policy gate stay the authority.
 */
interface FetchDispatcher
{
    public function dispatch(FetchRequest $request, int $delaySeconds = 0): void;
}
