<?php

namespace App\Modules\Summaries\Infrastructure;

use App\Modules\Summaries\Application\BuildSummaryInput;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Application\Contracts\AiUsageLedger;
use App\Modules\Summaries\Application\Contracts\SummaryCandidateReader;
use App\Modules\Summaries\Application\Contracts\SummaryJobDispatcher;
use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Contracts\SummaryProviderProfile;
use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\DispatchSummaryWork;
use App\Modules\Summaries\Application\GateSummary;
use App\Modules\Summaries\Application\GenerateSummary;
use App\Modules\Summaries\Domain\AiBudget;
use App\Modules\Summaries\Domain\SummaryProviderNotConfigured;
use App\Modules\Summaries\Infrastructure\Fake\FakeSummaryProvider;
use App\Modules\Summaries\Infrastructure\Gemini\GeminiHttpClient;
use App\Modules\Summaries\Infrastructure\Gemini\GeminiSummaryProvider;
use App\Modules\Summaries\Infrastructure\Jobs\QueueSummaryJobDispatcher;
use App\Modules\Summaries\Infrastructure\Persistence\DatabaseAiSettingsRepository;
use App\Modules\Summaries\Infrastructure\Persistence\DatabaseAiUsageLedger;
use App\Modules\Summaries\Infrastructure\Persistence\DatabaseSummaryCandidateReader;
use App\Modules\Summaries\Infrastructure\Persistence\EloquentSummaryRepository;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Summaries contracts. The provider is the fake while
 * `sift.fakes.gemini` is on (the default in local and testing), otherwise
 * Gemini when a key and model are configured; with neither, resolving it fails
 * loudly instead of falling back silently.
 */
final class SummariesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SummaryRepository::class, EloquentSummaryRepository::class);
        $this->app->bind(AiSettingsRepository::class, DatabaseAiSettingsRepository::class);
        $this->app->bind(AiUsageLedger::class, DatabaseAiUsageLedger::class);
        $this->app->bind(SummaryCandidateReader::class, DatabaseSummaryCandidateReader::class);
        $this->app->bind(SummaryJobDispatcher::class, QueueSummaryJobDispatcher::class);
        $this->app->bind(SummaryProviderProfile::class, ConfiguredSummaryProviderProfile::class);

        $this->app->singleton(FakeSummaryProvider::class);
        $this->app->bind(SummaryProvider::class, fn (Application $app): SummaryProvider => $this->provider($app));

        $this->app->bind(AiBudget::class, static fn (): AiBudget => new AiBudget(
            requestsPerDay: config()->integer('sift.ai.budget.requests_per_day'),
            inputTokensPerDay: config()->integer('sift.ai.budget.input_tokens_per_day'),
            costMicroUsdPerDay: config()->integer('sift.ai.budget.cost_micro_usd_per_day'),
            inputPriceMicroUsdPerMillion: config()->integer('sift.ai.price.input_micro_usd_per_million_tokens'),
            outputPriceMicroUsdPerMillion: config()->integer('sift.ai.price.output_micro_usd_per_million_tokens'),
        ));

        $this->app->when(GateSummary::class)->needs('$language')->give(static fn (): string => config()->string('sift.ai.language'));
        $this->app->when(DispatchSummaryWork::class)->needs('$batchSize')->give(static fn (): int => config()->integer('sift.ai.batch_size'));
        $this->app->when(GenerateSummary::class)->needs(Closure::class)->give(
            static fn (Application $app): Closure => static fn (): SummaryProvider => $app->make(SummaryProvider::class),
        );
        $this->app->when(GenerateSummary::class)->needs('$maxAttempts')->give(static fn (): int => config()->integer('sift.ai.max_attempts'));
        $this->app->when(GenerateSummary::class)->needs('$maxOutputTokens')->give(static fn (): int => config()->integer('sift.ai.max_output_tokens'));

        $this->app->bind(BuildSummaryInput::class);
    }

    private function provider(Application $app): SummaryProvider
    {
        if (config()->boolean('sift.fakes.gemini')) {
            return $app->make(FakeSummaryProvider::class);
        }

        if (! $app->make(SummaryProviderProfile::class)->current()->configured) {
            throw SummaryProviderNotConfigured::fakeDisabledAndNoRealProvider();
        }

        return new GeminiSummaryProvider(
            new GeminiHttpClient(
                config()->string('sift.ai.api_base'),
                (string) config('sift.ai.api_key'),
                config()->integer('sift.ai.timeout_seconds'),
            ),
            (string) config('sift.ai.model'),
            config()->integer('sift.ai.max_output_tokens'),
        );
    }
}
