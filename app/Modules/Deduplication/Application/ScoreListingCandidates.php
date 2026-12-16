<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterAutoMerger;
use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\NewDedupCandidate;
use App\Modules\Deduplication\Application\Data\ScoreCandidatesResult;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Domain\PairSimilarity;
use App\Modules\Deduplication\Domain\SimilarityConfig;
use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Shared\Clock\Clock;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Str;

/**
 * Indexes blocking keys for a listing's current snapshot, fetches bounded
 * cross-source candidates, honours manual pair overrides first, scores pairs
 * with PairSimilarity (`similarity-2`), persists review/automatic rows
 * idempotently, and delegates automatic/SAME merges to ClusterAutoMerger.
 */
final readonly class ScoreListingCandidates
{
    public function __construct(
        private SnapshotFactsReader $snapshots,
        private EmployerRepository $employers,
        private IndexListingBlockingKeys $indexer,
        private CandidateFinder $finder,
        private DedupCandidateRepository $candidates,
        private DedupOverrideRepository $overrides,
        private BuildSimilarityInput $buildSimilarityInput,
        private PairSimilarity $scorer,
        private ClusterAutoMerger $autoMerger,
        private Config $config,
        private Clock $clock,
    ) {}

    public function forListing(string $listingId): ScoreCandidatesResult
    {
        $facts = $this->snapshots->currentForListings([$listingId])[$listingId] ?? null;

        if ($facts === null) {
            return new ScoreCandidatesResult(0, 0, 0, 0, 0, 0, 0);
        }

        return $this->forSnapshot($facts);
    }

    public function forSnapshot(SnapshotFacts $facts): ScoreCandidatesResult
    {
        $keys = $this->indexer->forSnapshot($facts);
        $lookup = $this->finder->forListing($facts->listingId, excludeDifferentOverrides: false);

        $overridesByOther = [];

        foreach ($this->overrides->activeForListing($facts->listingId) as $override) {
            $other = $override->pair->other($facts->listingId);

            if ($other !== null) {
                $overridesByOther[$other] = $override;
            }
        }

        // Also include listings with an active SAME override even if their blocking keys drifted.
        $candidateIds = $lookup->candidateListingIds;

        foreach ($overridesByOther as $otherId => $override) {
            if ($override->kind === OverrideKind::Same && ! in_array($otherId, $candidateIds, true)) {
                $candidateIds[] = $otherId;
            }
        }

        sort($candidateIds);

        if ($candidateIds === []) {
            return new ScoreCandidatesResult(
                indexedKeys: count($keys),
                candidatesChecked: 0,
                stored: 0,
                autoMerged: 0,
                skippedOverrides: 0,
                skippedSeparate: 0,
                skippedBlocks: count($lookup->skippedBlocks),
            );
        }

        $candidateFactsById = $this->snapshots->currentForListings($candidateIds);
        $employerIds = [];

        if ($facts->employerId !== null) {
            $employerIds[$facts->employerId] = true;
        }

        foreach ($candidateFactsById as $candidateFacts) {
            if ($candidateFacts->employerId !== null) {
                $employerIds[$candidateFacts->employerId] = true;
            }
        }

        $aliasesByEmployer = $this->employers->aliasesForEmployers(array_keys($employerIds));
        $selfAliases = $facts->employerId === null ? [] : ($aliasesByEmployer[$facts->employerId] ?? []);
        $selfInput = ($this->buildSimilarityInput)($facts, $selfAliases);

        $similarityConfig = new SimilarityConfig(
            autoThreshold: max(1, (int) $this->config->integer('sift.deduplication.similarity_auto_threshold', 90)),
            reviewThreshold: max(1, (int) $this->config->integer('sift.deduplication.similarity_review_threshold', 75)),
            publicationWindowDays: max(1, (int) $this->config->integer('sift.deduplication.publication_window_days', 14)),
        );

        $now = $this->clock->now()->toDateTimeImmutable();
        $checked = 0;
        $stored = 0;
        $autoMerged = 0;
        $skippedOverrides = 0;
        $skippedSeparate = 0;

        foreach ($candidateIds as $candidateId) {
            $checked++;
            $override = $overridesByOther[$candidateId] ?? null;

            if ($override !== null && $override->kind === OverrideKind::Different) {
                $skippedOverrides++;

                continue;
            }

            $candidateFacts = $candidateFactsById[$candidateId] ?? null;

            if ($candidateFacts === null || $candidateFacts->sourceId === $facts->sourceId) {
                continue;
            }

            $pair = ListingPair::of($facts->listingId, $candidateId);

            if ($override !== null) {
                if ($facts->lifecycleStatus->isLive() && $candidateFacts->lifecycleStatus->isLive()) {
                    $merged = $this->autoMerger->mergeListings(
                        firstListingId: $pair->leftListingId,
                        secondListingId: $pair->rightListingId,
                        origin: MergeOrigin::Manual,
                        reason: 'Confirmed SAME override: '.$override->reason,
                    );

                    if ($merged) {
                        $autoMerged++;
                    }
                }

                continue;
            }

            $candidateAliases = $candidateFacts->employerId === null ? [] : ($aliasesByEmployer[$candidateFacts->employerId] ?? []);
            $candidateInput = ($this->buildSimilarityInput)($candidateFacts, $candidateAliases);
            $result = $this->scorer->score($selfInput, $candidateInput, $similarityConfig);

            if ($result->decision === CandidateDecision::Separate) {
                $skippedSeparate++;

                continue;
            }

            [$leftFacts, $rightFacts] = $pair->leftListingId === $facts->listingId
                ? [$facts, $candidateFacts]
                : [$candidateFacts, $facts];

            $inputHash = $this->inputHash($leftFacts, $rightFacts);
            $candidateRowId = (string) Str::uuid7();

            $inserted = $this->candidates->insertIfAbsent(
                new NewDedupCandidate(
                    id: $candidateRowId,
                    pair: $pair,
                    ruleVersion: $result->ruleVersion,
                    inputHash: $inputHash,
                    score: $result->score,
                    proposedDecision: $result->decision,
                    evidence: $result->toArray(),
                ),
                $now,
            );

            if ($inserted) {
                $stored++;
            }

            if ($result->decision === CandidateDecision::Automatic
                && $facts->lifecycleStatus->isLive()
                && $candidateFacts->lifecycleStatus->isLive()) {
                $merged = $this->autoMerger->mergeListings(
                    firstListingId: $pair->leftListingId,
                    secondListingId: $pair->rightListingId,
                    origin: MergeOrigin::Automatic,
                    reason: sprintf('Automatic merge from %s score %d.', $result->ruleVersion, $result->score),
                    score: $result->score,
                    evidence: $result->toArray(),
                    candidateId: $inserted ? $candidateRowId : null,
                );

                if ($merged) {
                    $autoMerged++;
                }
            }
        }

        return new ScoreCandidatesResult(
            indexedKeys: count($keys),
            candidatesChecked: $checked,
            stored: $stored,
            autoMerged: $autoMerged,
            skippedOverrides: $skippedOverrides,
            skippedSeparate: $skippedSeparate,
            skippedBlocks: count($lookup->skippedBlocks),
        );
    }

    private function inputHash(SnapshotFacts $left, SnapshotFacts $right): string
    {
        $payload = json_encode([
            'leftSnapshotId' => $left->snapshotId,
            'leftContentHash' => $left->contentHash,
            'rightSnapshotId' => $right->snapshotId,
            'rightContentHash' => $right->contentHash,
            'ruleVersion' => DeduplicationVersions::SIMILARITY,
        ], JSON_THROW_ON_ERROR);

        return hash('sha256', $payload);
    }
}
