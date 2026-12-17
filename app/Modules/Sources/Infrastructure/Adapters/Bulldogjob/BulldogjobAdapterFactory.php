<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceAdapterFactory;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Infrastructure\Parsing\NextDataExtractor;
use App\Modules\Sources\Infrastructure\ScopeConfig;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository;

/**
 * Builds the Bulldogjob adapter with its policy-bound HTTP client and
 * admin-configured skill list slugs from `config/sift.php`.
 */
final readonly class BulldogjobAdapterFactory implements SourceAdapterFactory
{
    public function __construct(
        private NextDataExtractor $nextData,
        private JobListParser $parser,
        private JobDetailParser $detailParser,
        private BulldogjobCandidateMapper $mapper,
        private Clock $clock,
        private Repository $config,
    ) {}

    public function make(SourceHttpClient $client): SourceAdapter
    {
        $skills = ScopeConfig::terms($this->config, 'sift.sources.bulldogjob.lists', ['PHP', 'Laravel', 'TypeScript', 'Playwright'], lowercase: false);

        return new BulldogjobAdapter(
            client: $client,
            nextData: $this->nextData,
            parser: $this->parser,
            detailParser: $this->detailParser,
            mapper: $this->mapper,
            clock: $this->clock,
            skills: $skills,
            maxFetchesPerRun: max(0, $this->config->integer('sift.sources.bulldogjob.max_fetches_per_run', 120)),
            recheckAfterDays: max(1, $this->config->integer('sift.sources.bulldogjob.recheck_after_days', 3)),
        );
    }
}
