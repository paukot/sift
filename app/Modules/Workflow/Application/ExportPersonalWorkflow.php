<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Data\JobNote;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * One user's whole private workflow as plain data: states, the status
 * timeline, notes and tags, keyed by vacancy (cluster) id. This is the
 * personal export; ordinary market exports never include any of it
 * (docs/08, section 12). It reads only the given user's rows.
 */
final readonly class ExportPersonalWorkflow
{
    public const FORMAT_VERSION = 1;

    public function __construct(
        private JobStateRepository $states,
        private JobNoteRepository $notes,
        private JobTagRepository $tags,
        private Clock $clock,
    ) {}

    /**
     * @return array{
     *     formatVersion: int,
     *     exportedAt: string,
     *     states: list<array<string, string|null>>,
     *     events: list<array<string, string|null>>,
     *     notes: list<array<string, string>>,
     *     tags: list<array{clusterId: string, name: string}>
     * }
     */
    public function __invoke(string $userId): array
    {
        return [
            'formatVersion' => self::FORMAT_VERSION,
            'exportedAt' => $this->clock->now()->format(DATE_ATOM),
            'states' => array_map(fn (JobState $state): array => [
                'clusterId' => $state->clusterId,
                'status' => $state->status->value,
                'appliedListingId' => $state->appliedListingId,
                'savedAt' => $this->time($state->savedAt),
                'appliedAt' => $this->time($state->appliedAt),
                'dismissedAt' => $this->time($state->dismissedAt),
                'archivedAt' => $this->time($state->archivedAt),
                'followUpOn' => $state->followUpOn?->format('Y-m-d'),
                'nextAction' => $state->nextAction,
                'createdAt' => $this->time($state->createdAt),
                'updatedAt' => $this->time($state->updatedAt),
            ], $this->states->allOfUser($userId)),
            'events' => array_map(fn (JobStateChange $change): array => [
                'clusterId' => $change->clusterId,
                'from' => $change->from->value,
                'to' => $change->to->value,
                'origin' => $change->origin->value,
                'reason' => $change->reason,
                'occurredAt' => $this->time($change->occurredAt),
            ], $this->states->allChangesOfUser($userId)),
            'notes' => array_map(fn (JobNote $note): array => [
                'clusterId' => $note->clusterId,
                'body' => $note->body,
                'createdAt' => $this->time($note->createdAt) ?? '',
            ], $this->notes->allOfUser($userId)),
            'tags' => $this->tags->assignmentsOfUser($userId),
        ];
    }

    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->format(DATE_ATOM);
    }
}
