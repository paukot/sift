<?php

namespace App\Modules\Summaries\Application\Contracts;

use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Application\Data\SummaryResult;
use App\Modules\Summaries\Domain\SummaryUnavailable;

/**
 * Port to an AI summary provider (docs/07). Implementations receive only the
 * compact, permitted input of the request, never call tools, and return
 * structured output that the application validates again. A real Gemini
 * adapter must pass tests/Contracts/SummaryProviderContractTest.
 */
interface SummaryProvider
{
    /**
     * @throws SummaryUnavailable When the provider cannot answer; this is the only failure it may raise.
     */
    public function summarize(SummaryRequest $request): SummaryResult;
}
