<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\ApplicationPage;
use App\Modules\Workflow\Application\Data\ApplicationQuery;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * Everything the user has applied to, in one list: the vacancies of Sift whose
 * status is an application stage and the applications entered by hand, one page
 * of them at a time. It reads only the given user's rows.
 */
final readonly class ListApplications
{
    public function __construct(
        private JobStateRepository $states,
        private JobNoteRepository $notes,
        private ExternalApplicationRepository $external,
        private CvRepository $cvs,
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private SourceCatalog $sources,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId, ApplicationQuery $query = new ApplicationQuery): ApplicationPage
    {
        $cvNames = array_column($this->cvs->allOfUser($userId), 'name', 'id');
        $rows = [
            ...$this->siftRows($userId, $cvNames),
            ...array_map(fn (ExternalApplication $application): ApplicationRow => $this->manualRow($application, $cvNames), $this->external->allOfUser($userId)),
        ];
        $rows = array_values(array_filter($rows, static fn (ApplicationRow $row): bool => ($query->stage === null || $row->stage === $query->stage)
            && ($query->kind === null || $row->kind === $query->kind)));

        usort($rows, fn (ApplicationRow $a, ApplicationRow $b): int => $this->compare($a, $b, $query));

        $perPage = max(1, $query->perPage);
        $lastPage = max(1, (int) ceil(count($rows) / $perPage));
        $page = min(max(1, $query->page), $lastPage);

        return new ApplicationPage(array_slice($rows, ($page - 1) * $perPage, $perPage), $page, $perPage, count($rows));
    }

    /**
     * By the chosen column in the chosen direction. A missing date is last in
     * either direction; ties go to the latest application, then the title.
     */
    private function compare(ApplicationRow $a, ApplicationRow $b, ApplicationQuery $query): int
    {
        $value = static fn (ApplicationRow $row): string|int|null => match ($query->sort) {
            'stage' => (int) array_search($row->stage, ApplicationRow::STAGES, true),
            'follow_up' => $row->followUpOn,
            'quiet' => $row->quietDays,
            default => $row->appliedOn,
        };
        $left = $value($a);
        $right = $value($b);

        if ($left !== $right) {
            if ($left === null || $right === null) {
                return $left === null ? 1 : -1;
            }

            return ($left <=> $right) * ($query->direction === 'asc' ? 1 : -1);
        }

        return [$b->appliedOn, $a->title, $a->id] <=> [$a->appliedOn, $b->title, $b->id];
    }

    /**
     * @param  array<string, string>  $cvNames  by CV id
     * @return list<ApplicationRow>
     */
    private function siftRows(string $userId, array $cvNames): array
    {
        $states = $this->states->inStatuses($userId, JobStatus::applicationStages());

        if ($states === []) {
            return [];
        }

        $clusterIds = array_map(static fn (JobState $state): string => $state->clusterId, $states);
        $representatives = $this->clusters->representativeListingIds($clusterIds);
        $applied = array_filter(array_map(static fn (JobState $state): ?string => $state->appliedListingId, $states));
        $facts = $this->snapshots->currentForListings(array_values(array_unique([...array_values($representatives), ...$applied])));
        $notes = $this->notes->latestByCluster($userId, $clusterIds);
        $changes = $this->states->lastChangedAt($userId, $clusterIds);
        $boards = [];

        foreach ($this->sources->all() as $source) {
            $boards[$source->code] = ($source->policy->terms->showSourceName ?? true) ? $source->name : 'Original listing';
        }

        return array_map(function (JobState $state) use ($representatives, $facts, $notes, $changes, $boards, $cvNames): ApplicationRow {
            $vacancy = $facts[$representatives[$state->clusterId] ?? ''] ?? null;
            $through = $state->appliedListingId === null ? null : ($facts[$state->appliedListingId] ?? null);

            return new ApplicationRow(
                kind: ApplicationRow::SIFT,
                id: $state->clusterId,
                title: $vacancy->title ?? '(No title)',
                company: $vacancy?->employerName,
                url: null,
                appliedOn: $state->appliedAt?->format('Y-m-d'),
                stage: $state->status->value,
                followUpOn: $state->followUpOn?->format('Y-m-d'),
                nextAction: $state->nextAction,
                channel: $through === null ? null : ($boards[$through->sourceCode] ?? $through->sourceCode),
                note: $notes[$state->clusterId] ?? null,
                moves: $this->stages(array_filter(JobStatus::applicationStages(), $state->status->canMoveTo(...))),
                quietDays: $this->quietDays($state->status, $state->appliedAt, $changes[$state->clusterId] ?? $state->updatedAt),
                cvId: $state->cvId,
                cvName: $cvNames[$state->cvId ?? ''] ?? null,
            );
        }, $states);
    }

    /**
     * @param  array<string, string>  $cvNames  by CV id
     */
    private function manualRow(ExternalApplication $application, array $cvNames): ApplicationRow
    {
        $details = $application->details;

        return new ApplicationRow(
            kind: ApplicationRow::MANUAL,
            id: $application->id,
            title: $details->title,
            company: $details->company,
            url: $details->url,
            appliedOn: $details->appliedOn->format('Y-m-d'),
            stage: $details->status->value,
            followUpOn: $details->followUpOn?->format('Y-m-d'),
            nextAction: $details->nextAction,
            channel: $details->channel,
            note: $details->notes,
            moves: $this->stages(array_filter(JobStatus::applicationStages(), static fn (JobStatus $stage): bool => $stage !== $details->status)),
            quietDays: $this->quietDays($details->status, $details->appliedOn, $application->updatedAt),
            cvId: $details->cvId,
            cvName: $cvNames[$details->cvId ?? ''] ?? null,
        );
    }

    /**
     * Days without news: since it was sent while it waits for a first answer,
     * otherwise since it was last moved.
     */
    private function quietDays(JobStatus $stage, ?DateTimeImmutable $appliedAt, DateTimeImmutable $changedAt): ?int
    {
        if (! in_array($stage, JobStatus::liveStages(), true)) {
            return null;
        }

        $since = $stage === JobStatus::Applied && $appliedAt !== null ? $appliedAt : $changedAt;

        return (int) $this->clock->now()->startOfDay()->diffInDays($since->format('Y-m-d'), true);
    }

    /**
     * @param  array<JobStatus>  $stages
     * @return list<string>
     */
    private function stages(array $stages): array
    {
        return array_values(array_map(static fn (JobStatus $stage): string => $stage->value, $stages));
    }
}
