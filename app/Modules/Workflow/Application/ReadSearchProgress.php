<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\FollowUp;
use App\Modules\Workflow\Application\Data\SearchProgress;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;

/**
 * The follow-ups due within a week or already late, and the applications still
 * under way, over Sift vacancies and hand-entered applications together. It
 * reads only the given user's rows.
 */
final readonly class ReadSearchProgress
{
    public const DAYS_AHEAD = 7;

    private const LIVE_STAGES = [JobStatus::Applied, JobStatus::Interviewing, JobStatus::Offer];

    public function __construct(
        private JobStateRepository $states,
        private ExternalApplicationRepository $external,
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId): SearchProgress
    {
        $today = $this->clock->now()->toDateTimeImmutable();
        $until = $today->modify('+'.self::DAYS_AHEAD.' days');
        $day = $today->format('Y-m-d');

        $followUps = [
            ...$this->siftFollowUps($this->states->followUpsUntil($userId, $until), $day),
            ...array_map(static function (ExternalApplication $application) use ($day): FollowUp {
                $due = (string) $application->details->followUpOn?->format('Y-m-d');

                return new FollowUp(
                    ApplicationRow::MANUAL, $application->id, $application->details->title, $application->details->company,
                    $due, $due < $day, $application->details->nextAction,
                );
            }, $this->external->followUpsUntil($userId, $until)),
        ];
        usort($followUps, static fn (FollowUp $a, FollowUp $b): int => [$a->dueOn, $a->title, $a->id] <=> [$b->dueOn, $b->title, $b->id]);

        $vacancies = $this->states->countByStatus($userId);
        $entries = $this->external->countByStatus($userId);
        $inProgress = [];

        foreach (self::LIVE_STAGES as $stage) {
            $inProgress[$stage->value] = ($vacancies[$stage->value] ?? 0) + ($entries[$stage->value] ?? 0);
        }

        return new SearchProgress($followUps, $inProgress);
    }

    /**
     * @param  list<JobState>  $states
     * @return list<FollowUp>
     */
    private function siftFollowUps(array $states, string $today): array
    {
        if ($states === []) {
            return [];
        }

        $representatives = $this->clusters->representativeListingIds(array_map(static fn (JobState $state): string => $state->clusterId, $states));
        $facts = $this->snapshots->currentForListings(array_values($representatives));

        return array_map(static function (JobState $state) use ($representatives, $facts, $today): FollowUp {
            $vacancy = $facts[$representatives[$state->clusterId] ?? ''] ?? null;
            $due = (string) $state->followUpOn?->format('Y-m-d');

            return new FollowUp(
                ApplicationRow::SIFT, $state->clusterId, $vacancy->title ?? '(No title)', $vacancy?->employerName,
                $due, $due < $today, $state->nextAction,
            );
        }, $states);
    }
}
