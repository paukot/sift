<?php

namespace App\Modules\Analytics\Application\Contracts;

/**
 * Queues the build of one day's facts.
 */
interface FactBuildDispatcher
{
    public function dispatch(string $date): void;
}
