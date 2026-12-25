<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\SnapshotFacts;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Matching\Domain\OpenUntil;
use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Contracts\FollowUpSettings;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\SearchReminder;
use App\Modules\Workflow\Application\Data\SearchReminders;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStatus;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * What the user should not miss: follow-ups due today or late for applications
 * still under way, saved or shortlisted vacancies about to expire, and
 * vacancies they applied to that every board has taken down. Days are the
 * user's own. It reads only the given user's rows and carries no typed notes.
 */
final readonly class ReadSearchReminders
{
    public const CLOSING_WITHIN_DAYS = 3;

    public function __construct(
        private JobStateRepository $states,
        private ExternalApplicationRepository $external,
        private ClusterRepository $clusters,
        private SnapshotFactsReader $snapshots,
        private FollowUpSettings $settings,
        private Clock $clock,
    ) {}

    /**
     * @param  DateTimeImmutable  $takenDownSince  vacancies taken down before this are left out, because the user was told already
     */
    public function __invoke(string $userId, DateTimeImmutable $takenDownSince): SearchReminders
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $timezone = $this->settings->of($userId)->timezone;
        $today = $now->setTimezone($timezone);
        $latest = $now->modify('+'.self::CLOSING_WITHIN_DAYS.' days');
        $live = JobStatus::liveStages();

        $due = array_filter($this->states->followUpsUntil($userId, $today), static fn (JobState $state): bool => in_array($state->status, $live, true));
        $applied = $this->states->inStatuses($userId, $live);
        $kept = $this->states->inStatuses($userId, [JobStatus::Saved, JobStatus::Shortlisted]);
        $clusterIds = array_values(array_unique(array_map(static fn (JobState $state): string => $state->clusterId, [...$due, ...$applied, ...$kept])));
        $representatives = $this->clusters->representativeListingIds($clusterIds);
        $members = $this->clusters->memberListingIdsByCluster($clusterIds);
        $facts = $this->snapshots->currentForListings(array_values(array_unique(array_merge(array_values($representatives), ...array_values($members)))));

        $remind = static function (string $clusterId, string $on) use ($representatives, $facts): SearchReminder {
            $vacancy = $facts[$representatives[$clusterId] ?? ''] ?? null;

            return new SearchReminder(ApplicationRow::SIFT, $clusterId, $vacancy->title ?? '(No title)', $vacancy?->employerName, $on);
        };
        $listings = static fn (string $clusterId): array => array_values(array_intersect_key($facts, array_flip($members[$clusterId] ?? [])));

        $followUps = array_map(static fn (JobState $state): SearchReminder => $remind($state->clusterId, (string) $state->followUpOn?->format('Y-m-d')), array_values($due));
        $closing = [];
        $takenDown = [];

        foreach ($this->external->followUpsUntil($userId, $today) as $application) {
            if (in_array($application->details->status, $live, true)) {
                $followUps[] = $this->manual($application);
            }
        }

        foreach ($kept as $state) {
            $openUntil = OpenUntil::of(array_values(array_map(
                static fn (SnapshotFacts $listing): array => ['expiresAt' => $listing->expiresAt, 'lastSeenAt' => $listing->lastSeenAt],
                array_filter($listings($state->clusterId), static fn (SnapshotFacts $listing): bool => $listing->lifecycleStatus !== LifecycleStatus::Removed),
            )));

            if ($openUntil !== null && $openUntil > $now && $openUntil <= $latest) {
                $closing[] = $remind($state->clusterId, $openUntil->setTimezone($timezone)->format('Y-m-d'));
            }
        }

        foreach ($applied as $state) {
            $removedAt = $this->removedAt($listings($state->clusterId));

            if ($removedAt !== null && $removedAt > $takenDownSince) {
                $takenDown[] = $remind($state->clusterId, $removedAt->setTimezone($timezone)->format('Y-m-d'));
            }
        }

        return new SearchReminders($this->earliestFirst($followUps), $this->earliestFirst($closing), $this->earliestFirst($takenDown));
    }

    /**
     * When the last of the boards took the vacancy down, or null while one still lists it.
     *
     * @param  list<SnapshotFacts>  $listings
     */
    private function removedAt(array $listings): ?DateTimeImmutable
    {
        $latest = null;

        foreach ($listings as $listing) {
            if ($listing->lifecycleStatus !== LifecycleStatus::Removed || $listing->removedAt === null) {
                return null;
            }

            if ($latest === null || $listing->removedAt > $latest) {
                $latest = $listing->removedAt;
            }
        }

        return $latest;
    }

    private function manual(ExternalApplication $application): SearchReminder
    {
        $details = $application->details;

        return new SearchReminder(ApplicationRow::MANUAL, $application->id, $details->title, $details->company, (string) $details->followUpOn?->format('Y-m-d'));
    }

    /**
     * @param  list<SearchReminder>  $reminders
     * @return list<SearchReminder>
     */
    private function earliestFirst(array $reminders): array
    {
        usort($reminders, static fn (SearchReminder $a, SearchReminder $b): int => [$a->on, $a->title, $a->id] <=> [$b->on, $b->title, $b->id]);

        return $reminders;
    }
}
