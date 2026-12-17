<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Data\FetchBudget;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Domain\SourcePolicy;
use Illuminate\Contracts\Config\Repository;

/**
 * Combines the three places that bound detail fetching: what the adapter
 * declares (SourceCapabilities), what the effective policy allows (requests
 * per minute) and the admin's configuration (config/sift.php,
 * `sources.<code>.max_fetches_per_run` and `.recheck_after_days`, which win
 * over the adapter, `ingestion.fetch.max_attempts` and
 * `ingestion.fetch.min_relevance_for_new`). The pipeline never
 * knows a board by name.
 */
final readonly class ResolveFetchBudget
{
    public function __construct(private Repository $config) {}

    public function __invoke(SourcePolicy $policy, SourceCapabilities $capabilities): FetchBudget
    {
        $fetches = $this->override($policy->sourceCode, 'max_fetches_per_run') ?? $capabilities->maxFetchesPerRun;
        $recheck = $this->override($policy->sourceCode, 'recheck_after_days') ?? $capabilities->recheckAfterDays;

        return new FetchBudget(
            maxFetchesPerRun: max(0, $fetches),
            recheckAfterDays: max(1, $recheck),
            requestsPerMinute: max(1, min($capabilities->safeRequestsPerMinute, $policy->terms->requestsPerMinute)),
            maxAttempts: max(1, $this->config->integer('sift.ingestion.fetch.max_attempts', 3)),
            minRelevanceForNew: max(0, min(100, $this->config->integer('sift.ingestion.fetch.min_relevance_for_new', 0))),
        );
    }

    /**
     * The policy's rate only, for jobs that have no adapter at hand.
     */
    public function forPolicy(SourcePolicy $policy): FetchBudget
    {
        return new FetchBudget(0, 1, max(1, $policy->terms->requestsPerMinute), max(1, $this->config->integer('sift.ingestion.fetch.max_attempts', 3)));
    }

    private function override(string $sourceCode, string $key): ?int
    {
        $value = $this->config->get('sift.sources.'.$sourceCode.'.'.$key);

        return is_numeric($value) ? (int) $value : null;
    }
}
