<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Infrastructure\Parsing\SitemapParser;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository;

/**
 * Builds the Just Join IT adapter around the registry's policy-bound client
 * and admin-configured scope/budget options from `config/sift.php`.
 */
final readonly class JustJoinItAdapterFactory implements SourceAdapterFactory
{
    public function __construct(
        private SitemapParser $sitemapParser,
        private OfferPageParser $offerPageParser,
        private JustJoinItCandidateMapper $mapper,
        private Clock $clock,
        private Repository $config,
    ) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        $configured = $this->config->get('sift.sources.just_join_it.categories', ['php', 'javascript', 'testing']);
        $categories = is_array($configured)
            ? array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? strtolower(trim($item)) : '',
                $configured,
            ), static fn (string $category): bool => $category !== ''))
            : ['php', 'javascript', 'testing'];

        return new JustJoinItAdapter(
            client: $client,
            sitemapParser: $this->sitemapParser,
            offerPageParser: $this->offerPageParser,
            mapper: $this->mapper,
            clock: $this->clock,
            inScopeCategories: $categories,
            maxFetchesPerRun: max(0, $this->config->integer('sift.sources.just_join_it.max_fetches_per_run', 40)),
            recheckAfterDays: max(1, $this->config->integer('sift.sources.just_join_it.recheck_after_days', 3)),
            maxPartsPerRun: max(1, $this->config->integer('sift.sources.just_join_it.max_parts_per_run', 10)),
        );
    }
}
