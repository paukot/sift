<?php

namespace App\Modules\Matching\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Data\ClusterSummary;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Matching\Application\Contracts\EvaluationReader;
use App\Modules\Matching\Application\Contracts\FeedMatchReader;
use App\Modules\Matching\Application\Contracts\FeedProjectionRepository;
use App\Modules\Matching\Application\Data\ClusterMatch;
use App\Modules\Matching\Application\Data\NewFeedItem;
use App\Modules\Matching\Domain\BestMatchSelector;
use App\Modules\Matching\Domain\EvaluationInput;
use App\Modules\Matching\Domain\InputSalary;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\MatchReasonSummarizer;
use App\Modules\Matching\Domain\OpenUntil;
use App\Modules\Matching\Domain\PostingFamily;
use App\Modules\Matching\Domain\PresetMatch;
use App\Modules\Notifications\Application\Contracts\MatchNotificationEnqueuer;
use App\Modules\Notifications\Application\Data\MatchNotificationTrigger;
use App\Modules\Workflow\Application\Contracts\JobStatusReader;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds the personal feed read model (docs/04, section 8). For one cluster it
 * finds, per user, the best eligible current match of that user's active
 * presets and writes one row from it, or removes the user's row when no such
 * match exists. The row's display columns come from the cluster's
 * representative listing; the source count, source codes, cities and contract
 * types from its live members, so a filter finds a vacancy by anything any of
 * its boards says.
 *
 * Every row is a pure function of the stored evaluations, clusters and
 * listings, so rebuilding is idempotent and a full rebuild equals what the
 * incremental updates produced. Times are cut to whole seconds, the precision
 * the feed orders by. A row that is created starts with the workflow status the
 * user already set on the vacancy; a row that exists keeps its status, which
 * only the workflow module changes.
 */
final readonly class ProjectFeed
{
    public const CHUNK_SIZE = 200;

    public function __construct(
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private FeedMatchReader $matches,
        private FeedProjectionRepository $feed,
        private BuildEvaluationInput $buildInput,
        private BestMatchSelector $selector,
        private JobStatusReader $statuses,
        private Clock $clock,
        private ?EvaluationReader $evaluations = null,
        private ?MatchNotificationEnqueuer $matchNotifications = null,
    ) {}

    /**
     * Rebuilds the cluster's rows for every user.
     *
     * @param  bool  $notify  whether a match may alert the user; false when nothing new was learned about the vacancy
     * @return int the number of rows written
     */
    public function forCluster(string $clusterId, bool $notify = true): int
    {
        $cluster = $this->clusters->find($clusterId);

        if ($cluster === null || $cluster->mergedIntoClusterId !== null) {
            $this->feed->deleteForClusterExcept($clusterId, []);

            return 0;
        }

        $memberIds = $this->clusters->memberListingIds($clusterId);
        $facts = $this->snapshots->currentForListings($memberIds);

        $bestByUser = $this->bestByUser($this->matches->currentMatches($memberIds));

        $representative = $facts[$cluster->representativeListingId] ?? ($facts === [] ? null : reset($facts));

        if ($representative === null) {
            $bestByUser = [];
        }

        $this->feed->deleteForClusterExcept($clusterId, array_keys($bestByUser));

        if ($representative === null || $bestByUser === []) {
            return 0;
        }

        $items = $this->items($cluster, $representative, $facts, $bestByUser);

        DB::transaction(function () use ($items, $bestByUser, $memberIds, $facts, $cluster, $notify): void {
            $this->feed->upsert($items);

            if (! $notify || $this->matchNotifications === null) {
                return;
            }

            $reasonsByEvaluationId = [];
            if ($this->evaluations !== null) {
                foreach ($this->evaluations->currentForListings($memberIds) as $stored) {
                    $reasonsByEvaluationId[$stored->id] = MatchReasonSummarizer::summarizeRawReasons($stored->reasons);
                }
            }

            foreach ($bestByUser as $userId => $best) {
                $winningSnapshot = $facts[$best->listingId] ?? null;

                $this->matchNotifications->enqueueForMatch(new MatchNotificationTrigger(
                    userId: $userId,
                    clusterId: $cluster->id,
                    presetId: $best->presetId,
                    presetVersionId: $best->presetVersionId,
                    presetName: $best->presetName,
                    score: $best->score,
                    reasons: $reasonsByEvaluationId[$best->evaluationId] ?? [],
                    hasMaterialChange: $winningSnapshot?->lastMaterialChangeAt !== null,
                    changeEventVersion: $winningSnapshot !== null ? 'snap:'.$winningSnapshot->snapshotId : '1',
                ));
            }
        });

        return count($items);
    }

    /**
     * Rebuilds every cluster the preset has an evaluation or a row for, after
     * its active version changed.
     *
     * @return int the number of rows written
     */
    public function forPreset(string $presetId): int
    {
        $written = 0;

        foreach ($this->feed->clusterIdsOfPreset($presetId) as $clusterId) {
            $written += $this->forCluster($clusterId);
        }

        return $written;
    }

    /**
     * Rebuilds every cluster, without alerts: a rebuild repeats what is stored.
     *
     * @return int the number of rows written
     */
    public function rebuildAll(): int
    {
        $written = 0;

        foreach ($this->clusters->clusterIdChunks(self::CHUNK_SIZE) as $chunk) {
            foreach ($chunk as $clusterId) {
                $written += $this->forCluster($clusterId, notify: false);
            }
        }

        return $written;
    }

    /**
     * @param  list<ClusterMatch>  $matches
     * @return array<string, PresetMatch> best match by user id
     */
    private function bestByUser(array $matches): array
    {
        $byUser = [];

        foreach ($matches as $match) {
            $byUser[$match->ownerUserId][] = $match->match;
        }

        $best = [];

        foreach ($byUser as $userId => $userMatches) {
            $selected = $this->selector->select($userMatches);

            if ($selected !== null) {
                $best[(string) $userId] = $selected;
            }
        }

        ksort($best);

        return $best;
    }

    /**
     * @param  array<string, SnapshotFacts>  $facts
     * @param  array<string, PresetMatch>  $bestByUser
     * @return list<NewFeedItem>
     */
    private function items(ClusterSummary $cluster, SnapshotFacts $representative, array $facts, array $bestByUser): array
    {
        $input = ($this->buildInput)($representative);
        $live = array_filter($facts, static fn (SnapshotFacts $snapshot): bool => $snapshot->lifecycleStatus->isLive());

        $sourceCodes = array_values(array_unique(array_map(static fn (SnapshotFacts $snapshot): string => $snapshot->sourceCode, $live)));
        sort($sourceCodes);

        $materialChange = null;
        $published = $representative->publishedAt;

        foreach ($facts as $snapshot) {
            if ($snapshot->lastMaterialChangeAt !== null && ($materialChange === null || $snapshot->lastMaterialChangeAt > $materialChange)) {
                $materialChange = $snapshot->lastMaterialChangeAt;
            }
        }

        $salary = $this->topSalary($input);
        $cities = $this->cities($live === [] ? [$representative] : $live);
        $contractTypes = $this->contractTypes($representative, $input, $live);
        $technologies = array_values(array_unique(array_map(static fn ($term): string => $term->code, $input->terms)));
        sort($technologies);

        $familyKey = PostingFamily::key($cluster->id, $representative->employerMatchName, $representative->normalizedTitle, $representative->employerIsAgency);
        $openUntil = OpenUntil::of(array_values(array_map(
            static fn (SnapshotFacts $snapshot): array => ['expiresAt' => $snapshot->expiresAt, 'lastSeenAt' => $snapshot->lastSeenAt],
            $live,
        )));

        $projectedAt = $this->whole($this->clock->now()->toDateTimeImmutable());
        $workflowStatuses = $this->statuses->statusesOfCluster($cluster->id);
        $items = [];

        foreach ($bestByUser as $userId => $best) {
            $items[] = new NewFeedItem(
                id: (string) Str::uuid7(),
                userId: $userId,
                clusterId: $cluster->id,
                representativeListingId: $representative->listingId,
                representativeSnapshotId: $representative->snapshotId,
                bestEvaluationId: $best->evaluationId,
                presetId: $best->presetId,
                presetVersionId: $best->presetVersionId,
                presetName: $best->presetName,
                score: $best->score,
                publishedAt: $published === null ? null : $this->whole($published),
                firstSeenAt: $this->whole($cluster->firstSeenAt),
                materialChangeAt: $materialChange === null ? null : $this->whole($materialChange),
                clusterStatus: $cluster->status,
                workflowStatus: $workflowStatuses[$userId] ?? JobStatus::New->value,
                sourceCount: count($live),
                sourceCodes: $sourceCodes,
                title: $representative->title,
                employerName: $representative->employerName,
                roleCode: $input->roleCode,
                seniorityCode: $input->seniorityCode,
                workMode: $input->workMode,
                hasSalary: $salary !== null,
                salaryMaxMinor: $salary?->upperBoundMinor(),
                salaryCurrency: $salary?->currency,
                salaryPeriod: $salary?->period,
                technologies: $technologies,
                cities: $cities,
                contractTypes: $contractTypes,
                projectionVersion: MatchingVersions::FEED_PROJECTION,
                projectedAt: $projectedAt,
                employerId: $representative->employerId,
                seniorityCodes: $input->allSeniorityCodes(),
                workModes: $input->allWorkModes(),
                familyKey: $familyKey,
                openUntil: $openUntil === null ? null : $this->whole($openUntil),
            );
        }

        return $items;
    }

    /**
     * The salary with the highest upper bound, for display.
     */
    private function topSalary(EvaluationInput $input): ?InputSalary
    {
        $top = null;

        foreach ($input->salaries as $salary) {
            if ($top === null || $salary->upperBoundMinor() > $top->upperBoundMinor()) {
                $top = $salary;
            }
        }

        return $top;
    }

    /**
     * @param  array<SnapshotFacts>  $snapshots
     * @return list<string> the city codes named by any of the snapshots, sorted
     */
    private function cities(array $snapshots): array
    {
        $cities = [];

        foreach ($snapshots as $snapshot) {
            foreach ($snapshot->locations as $location) {
                $city = $location['city'] ?? null;

                if (is_string($city) && $city !== '') {
                    $cities[$city] = $city;
                }
            }
        }

        sort($cities);

        return $cities;
    }

    /**
     * @param  array<SnapshotFacts>  $live
     * @return list<string> the contract type codes offered by any live member, sorted
     */
    private function contractTypes(SnapshotFacts $representative, EvaluationInput $input, array $live): array
    {
        $codes = $input->contractCodes;

        foreach ($live as $snapshot) {
            if ($snapshot->snapshotId !== $representative->snapshotId) {
                $codes = [...$codes, ...($this->buildInput)($snapshot)->contractCodes];
            }
        }

        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    private function whole(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimestamp($time->getTimestamp());
    }
}
