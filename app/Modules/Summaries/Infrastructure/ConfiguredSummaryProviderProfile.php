<?php

namespace App\Modules\Summaries\Infrastructure;

use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Data\ProviderProfile;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Infrastructure\Fake\FakeSummaryProvider;
use App\Modules\Summaries\Infrastructure\Gemini\GeminiSummaryProvider;

/**
 * Reads config/sift.php on every call, so tests and config reloads are seen.
 */
final class ConfiguredSummaryProviderProfile implements SummaryProviderProfile
{
    public function current(): ProviderProfile
    {
        if (config()->boolean('sift.fakes.gemini')) {
            return new ProviderProfile(FakeSummaryProvider::PROVIDER, FakeSummaryProvider::MODEL, SummaryContract::PROMPT_VERSION, configured: true, fake: true);
        }

        $model = (string) config('sift.ai.model');

        return new ProviderProfile(
            GeminiSummaryProvider::PROVIDER,
            $model,
            SummaryContract::PROMPT_VERSION,
            configured: $model !== '' && (string) config('sift.ai.api_key') !== '',
            fake: false,
        );
    }
}
