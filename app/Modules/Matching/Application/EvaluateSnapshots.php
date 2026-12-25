<?php

namespace App\Modules\Matching\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Matching\Application\Contracts\EvaluationRepository;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\EvaluationOutcome;
use App\Modules\Matching\Application\Data\NewEvaluation;
use App\Modules\Matching\Application\Data\PresetSummary;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Domain\EvaluationIdentity;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\MatchReasonSummarizer;
use App\Modules\Matching\Domain\PresetEvaluator;
use App\Modules\Notifications\Application\Contracts\MatchNotificationEnqueuer;
use App\Modules\Notifications\Application\Data\MatchNotificationTrigger;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Evaluates snapshots against the active preset versions and stores each
 * outcome once (docs/06, section 6).
 *
 * - Only a current snapshot is evaluated: a snapshot that a newer one replaced
 *   is skipped, because the newer snapshot's own event evaluates it.
 * - Only an active version of an enabled preset is evaluated. A named version
 *   that is no longer active (a rollback happened since the job was queued) is
 *   skipped.
 * - The evaluation points at its listing's cluster when it already has one;
 *   otherwise the cluster pointer is filled in when the listing is clustered.
 * - New evaluations update the listing's cluster feed rows straight away.
 * - The evaluation time is passed in, never read here, so a duplicate delivery
 *   computes the same input hash and writes nothing. History is never changed.
 */
final readonly class EvaluateSnapshots
{
    public function __construct(
        private SnapshotFactsReader $snapshots,
        private PresetRepository $presets,
        private EvaluationRepository $evaluations,
        private ClusterDirectory $clusters,
        private BuildEvaluationInput $buildInput,
        private PresetEvaluator $evaluator,
        private ProjectFeed $project,
        private Clock $clock,
        private ?MatchNotificationEnqueuer $matchNotifications = null,
    ) {}

    /**
     * @param  list<string>  $snapshotIds
     * @param  bool  $notify  false when only time has passed, which is no reason to alert anyone
     */
    public function __invoke(array $snapshotIds, ?string $presetVersionId, DateTimeImmutable $evaluatedAt, bool $notify = true): EvaluationOutcome
    {
        $versions = $this->versionsToRun($presetVersionId);

        if ($versions === []) {
            return new EvaluationOutcome(0, 0, count($snapshotIds));
        }

        $outcome = new EvaluationOutcome(0, 0, 0);

        foreach ($snapshotIds as $snapshotId) {
            $outcome = $outcome->plus($this->evaluateOne($snapshotId, $versions, $evaluatedAt, $notify));
        }

        return $outcome;
    }

    /**
     * @return list<PresetVersion>
     */
    private function versionsToRun(?string $presetVersionId): array
    {
        $active = $this->presets->activeVersions();

        if ($presetVersionId === null) {
            return $active;
        }

        return array_values(array_filter(
            $active,
            static fn (PresetVersion $version): bool => $version->id === $presetVersionId,
        ));
    }

    /**
     * @param  list<PresetVersion>  $versions
     */
    private function evaluateOne(string $snapshotId, array $versions, DateTimeImmutable $evaluatedAt, bool $notify): EvaluationOutcome
    {
        $facts = $this->snapshots->find($snapshotId);

        if ($facts === null || ! $facts->isCurrent) {
            return new EvaluationOutcome(0, 0, 1);
        }

        $input = null;
        $clusterId = null;
        $created = 0;
        $duplicates = 0;
        /** @var array<string, ?PresetSummary> $presetCache */
        $presetCache = [];

        foreach ($versions as $version) {
            $inputHash = EvaluationIdentity::hash(
                $facts->snapshotId,
                $facts->contentHash,
                $facts->hashVersion,
                $version->id,
                $version->configurationHash,
                $facts->dictionaryVersion,
                MatchingVersions::MATCHER,
                MatchingVersions::RANKING,
                $version->configuration->conversionVersion(),
                $evaluatedAt,
            );

            if ($this->evaluations->exists($inputHash)) {
                $duplicates++;

                continue;
            }

            $input ??= ($this->buildInput)($facts);
            $clusterId ??= $this->clusters->clusterIdOfListing($facts->listingId);
            $result = $this->evaluator->evaluate($version->configuration, $input, $evaluatedAt);
            $preset = $presetCache[$version->presetId] ??= $this->presets->find($version->presetId);

            $written = DB::transaction(function () use ($facts, $clusterId, $version, $evaluatedAt, $result, $inputHash, $preset, $notify): bool {
                $inserted = $this->evaluations->insertIfAbsent(new NewEvaluation(
                    id: (string) Str::uuid7(),
                    sourceListingId: $facts->listingId,
                    snapshotId: $facts->snapshotId,
                    clusterId: $clusterId,
                    presetVersionId: $version->id,
                    evaluatedAt: $evaluatedAt,
                    result: $result,
                    dictionaryVersion: $facts->dictionaryVersion,
                    inputHash: $inputHash,
                    createdAt: $this->clock->now()->toDateTimeImmutable(),
                ));

                if ($notify && $inserted && $result->eligible && $clusterId !== null && $preset !== null && $this->matchNotifications !== null) {
                    $this->matchNotifications->enqueueForMatch(new MatchNotificationTrigger(
                        userId: $preset->ownerUserId,
                        clusterId: $clusterId,
                        presetId: $preset->id,
                        presetVersionId: $version->id,
                        presetName: $preset->name,
                        score: $result->score,
                        reasons: MatchReasonSummarizer::summarizeDomainReasons($result->reasons),
                        hasMaterialChange: $facts->lastMaterialChangeAt !== null,
                        changeEventVersion: 'snap:'.$facts->snapshotId,
                    ));
                }

                return $inserted;
            });

            $written ? $created++ : $duplicates++;
        }

        if ($created > 0 && $clusterId !== null) {
            $this->project->forCluster($clusterId, $notify);
        }

        return new EvaluationOutcome($created, $duplicates, 0);
    }
}
