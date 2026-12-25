<?php

namespace App\Modules\Matching\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Data\ClusterMemberSummary;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Listings\Application\Data\ListingDetail;
use App\Modules\Listings\Application\Data\SalaryRangeSummary;
use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Matching\Application\Contracts\EvaluationReader;
use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Data\ClusterDetail;
use App\Modules\Matching\Application\Data\ClusterMemberView;
use App\Modules\Matching\Application\Data\ListingEvaluationView;
use App\Modules\Matching\Application\Data\PresetExplanation;
use App\Modules\Matching\Application\Data\PresetSummary;
use App\Modules\Matching\Application\Data\SalaryContextView;
use App\Modules\Matching\Application\Data\SkillFit;
use App\Modules\Matching\Application\Data\SkillView;
use App\Modules\Matching\Application\Data\StoredEvaluation;
use App\Modules\Matching\Domain\OpenUntil;
use App\Modules\Matching\Domain\ReasonCode;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Summaries\Application\Data\ListingSummaryView;
use App\Modules\Summaries\Application\ViewListingSummaries;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Application\ViewJobWorkflow;

/**
 * Everything the cluster page shows: each source listing with its link, salary
 * context and snapshot count, and, for every preset of the user, what the
 * stored evaluations of those listings decided, selected or not.
 *
 * The explanation reads stored evaluations of each listing's current snapshot
 * under the preset's active version. It never re-evaluates, so what is shown
 * is what the matcher decided and what the feed was built from. The user's
 * private workflow of the vacancy rides along for the page to manage, and any
 * AI summaries sit beside the source facts, never inside the explanation.
 */
final readonly class InspectCluster
{
    public function __construct(
        private ClusterRepository $clusters,
        private ListingDetailQuery $listings,
        private SourceCatalog $sources,
        private FeedReader $feed,
        private EvaluationReader $evaluations,
        private PresetRepository $presets,
        private ViewJobWorkflow $workflow,
        private ViewListingSummaries $summaries,
        private BlockedEmployers $blocked,
        private DescribeCompany $company,
    ) {}

    /**
     * @throws ClusterNotFound
     */
    public function __invoke(string $clusterId, string $userId): ClusterDetail
    {
        $cluster = $this->clusters->find($clusterId) ?? throw new ClusterNotFound("Cluster {$clusterId} was not found.");
        $feedItem = $this->feed->find($userId, $clusterId);
        $sources = $this->sourcesById();

        $memberships = [];

        foreach ($this->clusters->currentMembers($clusterId) as $membership) {
            $memberships[$membership->listingId] = $membership;
        }

        $members = [];
        $live = [];
        $company = null;

        foreach ($this->clusters->memberListingIds($clusterId) as $listingId) {
            $detail = $this->listings->find($listingId);

            if ($detail !== null) {
                if ($detail->lifecycleStatus !== LifecycleStatus::Removed) {
                    $live[] = ['expiresAt' => $detail->expiresAt, 'lastSeenAt' => $detail->lastSeenAt];
                }

                if ($listingId === $cluster->representativeListingId && $detail->employer !== null && $detail->currentSnapshot !== null) {
                    $company = ($this->company)($userId, $clusterId, $detail->employer->id, $detail->currentSnapshot->normalizedTitle);
                }

                $members[] = $this->member(
                    $detail,
                    $listingId === $cluster->representativeListingId,
                    $sources[$detail->sourceId] ?? null,
                    $memberships[$listingId] ?? null,
                );
            }
        }

        usort($members, static fn (ClusterMemberView $a, ClusterMemberView $b): int => [! $a->isRepresentative, ! $a->isLive, $a->firstSeenAt, $a->listingId] <=> [! $b->isRepresentative, ! $b->isLive, $b->firstSeenAt, $b->listingId]);

        $explanations = $this->explanations($userId, $members, $feedItem?->bestEvaluationId);

        return new ClusterDetail(
            id: $cluster->id,
            isClosed: $cluster->status === ClusterStatus::Closed,
            firstSeenAt: $cluster->firstSeenAt,
            lastActiveAt: $cluster->lastActiveAt,
            feedItem: $feedItem,
            members: $members,
            explanations: $explanations,
            workflow: ($this->workflow)($userId, $clusterId)->toArray(),
            summaries: array_map(
                static fn (ListingSummaryView $view): array => $view->toArray(),
                ($this->summaries)($userId, array_map(static fn (ClusterMemberView $member): string => $member->listingId, $members)),
            ),
            blockIdsByEmployerId: $this->blocked->blockIdsByEmployerId($userId),
            openUntil: OpenUntil::of($live),
            skillFit: $this->skillFit($explanations, $members),
            company: $company,
        );
    }

    /**
     * From the evaluation that put the vacancy in the feed, or without one from
     * the best evaluation of the first preset that has any.
     *
     * @param  list<PresetExplanation>  $explanations
     * @param  list<ClusterMemberView>  $members
     */
    private function skillFit(array $explanations, array $members): ?SkillFit
    {
        $names = [];

        foreach ($members as $member) {
            foreach ($member->skills as $skill) {
                $names[$skill->code] = $skill->name;
            }
        }

        $chosen = null;

        foreach ($explanations as $explanation) {
            foreach ($explanation->evaluations as $view) {
                if ($view->decidedFeed || $chosen === null) {
                    $chosen = [$explanation->presetName, $view->evaluation->reasons];
                }
            }
        }

        foreach ($chosen[1] ?? [] as $reason) {
            if ($reason['code'] === ReasonCode::StackFit->value) {
                $named = static fn (mixed $codes): array => array_values(array_map(static fn (string $code): string => $names[$code] ?? $code, array_filter((array) $codes, is_string(...))));

                return new SkillFit($chosen[0], $named($reason['evidence']['covered'] ?? []), $named($reason['evidence']['uncovered'] ?? []));
            }
        }

        return null;
    }

    /**
     * @return array<string, SourceOverview>
     */
    private function sourcesById(): array
    {
        $byId = [];

        foreach ($this->sources->all() as $source) {
            $byId[$source->id] = $source;
        }

        return $byId;
    }

    private function member(
        ListingDetail $detail,
        bool $isRepresentative,
        ?SourceOverview $source,
        ?ClusterMemberSummary $membership = null,
    ): ClusterMemberView {
        $snapshot = $detail->currentSnapshot;
        $skills = [];

        foreach ($snapshot->termsByRelation['skill'] ?? [] as $term) {
            $skills[] = new SkillView($term->displayName, $term->requirement->value, $term->code);
        }

        return new ClusterMemberView(
            listingId: $detail->id,
            isRepresentative: $isRepresentative,
            isLive: $detail->lifecycleStatus !== LifecycleStatus::Removed,
            lifecycleStatus: $detail->lifecycleStatus->value,
            sourceCode: $source->code ?? 'unknown',
            sourceName: $source->name ?? 'Unknown source',
            showSourceName: $source->policy->terms->showSourceName ?? true,
            canonicalUrl: $detail->canonicalUrl,
            title: $snapshot?->title,
            employerName: $detail->employer?->canonicalName,
            employerIsAgency: $detail->employer?->isAgency,
            roleName: $snapshot?->roleName,
            seniorityName: $snapshot?->seniorityName,
            workMode: $snapshot?->workMode?->value,
            officeFrequency: $snapshot?->officeFrequency,
            locations: $snapshot->locations ?? [],
            languages: $snapshot->languages ?? [],
            publishedAt: $detail->publishedAt,
            firstSeenAt: $detail->firstSeenAt,
            lastSeenAt: $detail->lastSeenAt,
            snapshotNumber: $snapshot?->snapshotNumber,
            snapshotCount: count($detail->snapshots),
            description: $snapshot?->description,
            salaries: array_map(static fn (SalaryRangeSummary $range): SalaryContextView => new SalaryContextView(
                $range->contractLabel,
                $range->amountMinMinor,
                $range->amountMaxMinor,
                $range->currency,
                $range->period->value,
                $range->taxBasis->value,
                $range->isExplicit,
            ), $snapshot->salaryRanges ?? []),
            skills: $skills,
            decisionType: $membership === null ? 'exact' : $membership->decisionType->value,
            ruleVersion: $membership === null ? 'exact-1' : $membership->ruleVersion,
            similarityScore: $membership?->similarityScore,
            employerId: $detail->employer?->id,
            matchKind: is_string($membership?->evidence['matchKind'] ?? null) ? $membership->evidence['matchKind'] : null,
        );
    }

    /**
     * @param  list<ClusterMemberView>  $members
     * @return list<PresetExplanation>
     */
    private function explanations(string $userId, array $members, ?string $decidingEvaluationId): array
    {
        $stored = $this->evaluations->currentForListings(array_map(static fn (ClusterMemberView $member): string => $member->listingId, $members));
        $byVersion = [];

        foreach ($stored as $evaluation) {
            $byVersion[$evaluation->presetVersionId][] = $evaluation;
        }

        $explanations = [];

        foreach ($this->presets->forOwner($userId) as $preset) {
            $explanations[] = $this->explanation($preset, $members, $byVersion, $decidingEvaluationId);
        }

        return $explanations;
    }

    /**
     * @param  list<ClusterMemberView>  $members
     * @param  array<string, list<StoredEvaluation>>  $byVersion
     */
    private function explanation(PresetSummary $preset, array $members, array $byVersion, ?string $decidingEvaluationId): PresetExplanation
    {
        $version = $preset->activeVersionId === null ? null : $this->presets->findVersion($preset->activeVersionId);

        if ($version === null) {
            return new PresetExplanation($preset->id, $preset->name, $preset->priority, $preset->enabled, null, null, null, null, []);
        }

        $views = [];

        foreach ($byVersion[$version->id] ?? [] as $evaluation) {
            foreach ($members as $member) {
                if ($member->listingId === $evaluation->listingId) {
                    $views[] = new ListingEvaluationView($evaluation, $member->sourceName, $member->isRepresentative, $evaluation->id === $decidingEvaluationId);
                }
            }
        }

        usort($views, static fn (ListingEvaluationView $a, ListingEvaluationView $b): int => [! $a->evaluation->eligible, -$a->evaluation->score, $a->evaluation->listingId] <=> [! $b->evaluation->eligible, -$b->evaluation->score, $b->evaluation->listingId]);

        return new PresetExplanation(
            presetId: $preset->id,
            presetName: $preset->name,
            priority: $preset->priority,
            enabled: $preset->enabled,
            versionId: $version->id,
            versionNumber: $version->version,
            eligibilityThreshold: $version->configuration->eligibilityThreshold,
            notificationThreshold: $version->configuration->notificationThreshold,
            evaluations: $views,
        );
    }
}
