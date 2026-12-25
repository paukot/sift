<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Contracts\KeptAdRepository;
use App\Modules\Workflow\Application\Contracts\SavedAnswerRepository;
use App\Modules\Workflow\Application\Data\Cv;
use App\Modules\Workflow\Application\Data\JobNote;
use App\Modules\Workflow\Application\Data\KeptAd;
use App\Modules\Workflow\Application\Data\SavedAnswer;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * One user's whole private workflow as plain data: states, the status
 * timeline, notes and tags, keyed by vacancy (cluster) id, the applications
 * entered by hand, the CV versions (without their files), the saved answers and
 * the kept ads. This is the personal export; ordinary market exports never
 * include any of it (docs/08, section 12). It reads only the given user's rows.
 */
final readonly class ExportPersonalWorkflow
{
    public const FORMAT_VERSION = 3;

    public function __construct(
        private JobStateRepository $states,
        private JobNoteRepository $notes,
        private JobTagRepository $tags,
        private ExternalApplicationRepository $applications,
        private CvRepository $cvs,
        private SavedAnswerRepository $answers,
        private KeptAdRepository $keptAds,
        private Clock $clock,
    ) {}

    /**
     * @return array{
     *     formatVersion: int,
     *     exportedAt: string,
     *     states: list<array<string, string|null>>,
     *     events: list<array<string, string|null>>,
     *     notes: list<array<string, string>>,
     *     tags: list<array{clusterId: string, name: string}>,
     *     applications: list<array<string, string|null>>,
     *     cvs: list<array<string, string|null>>,
     *     answers: list<array{label: string, body: string}>,
     *     keptAds: list<array<string, mixed>>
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
                'cvId' => $state->cvId,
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
            'applications' => array_map(fn (ExternalApplication $application): array => [
                'company' => $application->details->company,
                'title' => $application->details->title,
                'url' => $application->details->url,
                'appliedOn' => $application->details->appliedOn->format('Y-m-d'),
                'status' => $application->details->status->value,
                'channel' => $application->details->channel,
                'followUpOn' => $application->details->followUpOn?->format('Y-m-d'),
                'nextAction' => $application->details->nextAction,
                'notes' => $application->details->notes,
                'cvId' => $application->details->cvId,
                'createdAt' => $this->time($application->createdAt),
                'updatedAt' => $this->time($application->updatedAt),
            ], $this->applications->allOfUser($userId)),
            'cvs' => array_map(fn (Cv $cv): array => [
                'id' => $cv->id,
                'name' => $cv->name,
                'note' => $cv->note,
                'fileName' => $cv->fileName,
                'lastUsedAt' => $this->time($cv->lastUsedAt),
                'retiredAt' => $this->time($cv->retiredAt),
            ], $this->cvs->allOfUser($userId)),
            'answers' => array_map(static fn (SavedAnswer $answer): array => ['label' => $answer->label, 'body' => $answer->body], $this->answers->allOfUser($userId)),
            'keptAds' => array_map(static fn (KeptAd $ad): array => ['clusterId' => $ad->clusterId, ...$ad->toArray()], $this->keptAds->allOfUser($userId)),
        ];
    }

    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->format(DATE_ATOM);
    }
}
