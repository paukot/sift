<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository;

/**
 * Builds the Pracuj.pl adapter with its policy-bound HTTP client and
 * admin-configured keyword list settings from `config/sift.php`.
 */
final readonly class PracujPlAdapterFactory implements SourceAdapterFactory
{
    public function __construct(
        private NextDataExtractor $nextData,
        private GroupedOffersParser $parser,
        private OfferDetailParser $detailParser,
        private PracujPlCandidateMapper $mapper,
        private Clock $clock,
        private Repository $config,
    ) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        $configured = $this->config->get(
            'sift.sources.pracuj_pl.keywords',
            ['php', 'laravel', 'typescript', 'playwright', 'javascript'],
        );

        $keywords = is_array($configured)
            ? array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? strtolower(trim($item)) : '',
                $configured,
            ), static fn (string $keyword): bool => $keyword !== ''))
            : ['php', 'laravel', 'typescript', 'playwright', 'javascript'];

        $rawPages = $this->config->get('sift.sources.pracuj_pl.pages_per_keyword', 2);
        $pagesPerKeyword = is_numeric($rawPages) ? max(1, (int) $rawPages) : 2;
        $maxFetches = $this->config->get('sift.sources.pracuj_pl.max_fetches_per_run', 40);
        $recheckDays = $this->config->get('sift.sources.pracuj_pl.recheck_after_days', 3);

        return new PracujPlAdapter(
            client: $client,
            nextData: $this->nextData,
            parser: $this->parser,
            detailParser: $this->detailParser,
            mapper: $this->mapper,
            clock: $this->clock,
            keywords: $keywords,
            pagesPerKeyword: $pagesPerKeyword,
            maxFetchesPerRun: is_numeric($maxFetches) ? max(0, (int) $maxFetches) : 40,
            recheckAfterDays: is_numeric($recheckDays) ? max(1, (int) $recheckDays) : 3,
        );
    }
}
