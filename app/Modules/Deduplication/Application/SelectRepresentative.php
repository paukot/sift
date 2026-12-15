<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Domain\RepresentativeCandidate;
use App\Modules\Deduplication\Domain\RepresentativeSelector;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Domain\LifecycleStatus;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Chooses the representative listing of a cluster from its members' current
 * snapshots (docs/06, section 8). The ordering lives in RepresentativeSelector;
 * this class only turns stored facts into the ranks it compares.
 *
 * Completeness counts the known canonical fields: role, seniority, work mode,
 * employer, publication date, and the presence of a location, a language, a
 * salary and a technology.
 */
final readonly class SelectRepresentative
{
    public function __construct(
        private RepresentativeSelector $selector,
        private Config $config,
    ) {}

    /**
     * @param  array<string, SnapshotFacts>  $facts  current snapshot facts by listing id
     */
    public function __invoke(array $facts): string
    {
        $priorities = $this->config->get('sift.deduplication.source_priority', []);
        $priorities = is_array($priorities) ? $priorities : [];

        $candidates = [];

        foreach ($facts as $listingId => $snapshot) {
            $priority = $priorities[$snapshot->sourceCode] ?? null;

            $candidates[] = new RepresentativeCandidate(
                listingId: (string) $listingId,
                lifecycleRank: match ($snapshot->lifecycleStatus) {
                    LifecycleStatus::Active => RepresentativeSelector::LIFECYCLE_ACTIVE,
                    LifecycleStatus::Stale => RepresentativeSelector::LIFECYCLE_STALE,
                    LifecycleStatus::Removed => RepresentativeSelector::LIFECYCLE_REMOVED,
                },
                employerRank: match ($snapshot->employerIsAgency) {
                    false => RepresentativeSelector::EMPLOYER_DIRECT,
                    null => RepresentativeSelector::EMPLOYER_UNKNOWN,
                    true => RepresentativeSelector::EMPLOYER_AGENCY,
                },
                completeness: $this->completeness($snapshot),
                changedAt: $snapshot->lastMaterialChangeAt ?? $snapshot->firstSeenAt,
                sourcePriority: is_int($priority) ? $priority : PHP_INT_MAX,
            );
        }

        return $this->selector->select($candidates);
    }

    private function completeness(SnapshotFacts $snapshot): int
    {
        return count(array_filter([
            $snapshot->roleTermId !== null,
            $snapshot->seniorityTermId !== null,
            $snapshot->workMode !== null,
            $snapshot->employerName !== null,
            $snapshot->publishedAt !== null,
            $snapshot->locations !== [],
            $snapshot->languages !== [],
            $snapshot->salaries !== [],
            $snapshot->terms !== [],
        ]));
    }
}
