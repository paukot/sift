<?php

namespace App\Modules\Summaries\Application\Contracts;

interface SummaryJobDispatcher
{
    public function dispatch(string $jobId): void;
}
