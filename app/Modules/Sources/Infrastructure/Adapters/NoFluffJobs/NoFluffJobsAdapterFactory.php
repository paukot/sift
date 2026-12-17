<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository;

/**
 * Builds the No Fluff Jobs adapter around its policy-bound HTTP client and
 * admin-configured list slugs from `config/sift.php`.
 */
final readonly class NoFluffJobsAdapterFactory implements SourceAdapterFactory
{
    public function __construct(
        private ListPageParser $parser,
        private PostingDetailParser $detailParser,
        private NoFluffJobsCandidateMapper $mapper,
        private Clock $clock,
        private Repository $config,
    ) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        $configured = $this->config->get(
            'sift.sources.no_fluff_jobs.lists',
            ['php', 'laravel', 'typescript', 'playwright', 'testing'],
        );
        $lists = is_array($configured)
            ? array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? strtolower(trim($item)) : '',
                $configured,
            ), static fn (string $slug): bool => $slug !== ''))
            : ['php', 'laravel', 'typescript', 'playwright', 'testing'];

        return new NoFluffJobsAdapter(
            client: $client,
            parser: $this->parser,
            detailParser: $this->detailParser,
            mapper: $this->mapper,
            clock: $this->clock,
            listSlugs: $lists,
            pagesPerList: max(1, $this->config->integer('sift.sources.no_fluff_jobs.pages_per_list', 3)),
            maxFetchesPerRun: max(0, $this->config->integer('sift.sources.no_fluff_jobs.max_fetches_per_run', 40)),
            recheckAfterDays: max(1, $this->config->integer('sift.sources.no_fluff_jobs.recheck_after_days', 3)),
        );
    }
}
