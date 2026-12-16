<?php

namespace App\Modules\Summaries\Presentation\Http;

use App\Modules\Summaries\Application\Data\AiOverview;

/**
 * Settings page props. The API key is never part of them.
 */
final class AiSettingsPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function show(AiOverview $overview): array
    {
        $jobs = [];

        foreach ($overview->jobCounts as $state => $count) {
            $jobs[] = ['state' => $state, 'count' => $count];
        }

        return [
            'enabled' => $overview->enabled,
            'provider' => [
                'name' => $overview->provider->provider,
                'model' => $overview->provider->model,
                'promptVersion' => $overview->provider->promptVersion,
                'configured' => $overview->provider->configured,
                'fake' => $overview->provider->fake,
            ],
            'usage' => [
                'requests' => $overview->usedToday->requests,
                'requestsLimit' => $overview->budget->requestsPerDay,
                'inputTokens' => $overview->usedToday->inputTokens,
                'inputTokensLimit' => $overview->budget->inputTokensPerDay,
                'outputTokens' => $overview->usedToday->outputTokens,
                'costUsd' => number_format($overview->usedToday->costMicroUsd / 1_000_000, 4, '.', ''),
                'costLimitUsd' => number_format($overview->budget->costMicroUsdPerDay / 1_000_000, 2, '.', ''),
                'priced' => $overview->budget->inputPriceMicroUsdPerMillion > 0 || $overview->budget->outputPriceMicroUsdPerMillion > 0,
            ],
            'sources' => $overview->sources,
            'jobs' => $jobs,
            'urls' => ['update' => route('summaries.settings.update', absolute: false)],
        ];
    }
}
