<?php

namespace App\Modules\Operations\Presentation\Http\Controllers;

use App\Modules\Operations\Application\ResetCircuitBreaker;
use App\Modules\Operations\Application\SourceNotFound;
use App\Modules\Operations\Presentation\Http\Requests\ResetSourceCircuitRequest;
use Illuminate\Http\RedirectResponse;

final class SourceCircuitController
{
    public function reset(ResetSourceCircuitRequest $request, ResetCircuitBreaker $resetCircuit, string $sourceCode): RedirectResponse
    {
        try {
            $resetCircuit($sourceCode);
        } catch (SourceNotFound) {
            abort(404);
        }

        return back()->with('success', 'Circuit breaker reset. Polling may resume when the policy permits.');
    }
}
