<?php

namespace App\Modules\Sources\Infrastructure\Adapters\TheProtocol;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Infrastructure\Parsing\SitemapParser;
use App\Modules\Sources\Infrastructure\ScopeConfig;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository;

/**
 * Builds the `the_protocol` adapter around the registry's policy-bound client
 * and admin-configured keyword/budget settings from `config/sift.php`.
 */
final readonly class TheProtocolAdapterFactory implements SourceAdapterFactory
{
    private const DEFAULT_KEYWORDS = [
        'php', 'laravel', 'symfony', 'typescript', 'javascript', 'playwright', 'qa', 'test', 'tester',
    ];

    public function __construct(
        private SitemapParser $sitemapParser,
        private OfferDetailParser $offerDetailParser,
        private TheProtocolCandidateMapper $mapper,
        private Clock $clock,
        private Repository $config,
    ) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        $keywords = ScopeConfig::terms($this->config, 'sift.sources.the_protocol.slug_keywords', self::DEFAULT_KEYWORDS);

        return new TheProtocolAdapter(
            client: $client,
            sitemapParser: $this->sitemapParser,
            offerDetailParser: $this->offerDetailParser,
            mapper: $this->mapper,
            clock: $this->clock,
            slugKeywords: $keywords,
            maxFetchesPerRun: max(0, $this->config->integer('sift.sources.the_protocol.max_fetches_per_run', 120)),
            recheckAfterDays: max(1, $this->config->integer('sift.sources.the_protocol.recheck_after_days', 3)),
            maxPartsPerRun: max(1, $this->config->integer('sift.sources.the_protocol.max_parts_per_run', 10)),
        );
    }
}
