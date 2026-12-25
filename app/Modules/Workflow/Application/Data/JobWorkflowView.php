<?php

namespace App\Modules\Workflow\Application\Data;

use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use App\Modules\Workflow\Domain\JobStatus;
use DateTimeImmutable;

/**
 * Everything the vacancy page shows of the user's private workflow: the
 * current status and dates, the moves the rules allow from here, the timeline,
 * notes and tags. It is built for one user and never carries another user's
 * data.
 *
 * `toArray` is the shape handed to the page: plain values only, so the
 * presentation layer that renders it needs no workflow types.
 */
final readonly class JobWorkflowView
{
    /**
     * @param  list<JobStateChange>  $history  newest first
     * @param  list<JobNote>  $notes  newest first
     * @param  list<JobTag>  $tags
     * @param  list<string>  $knownTags  every tag name the user has
     */
    public function __construct(
        public ?JobState $state,
        public ?JobStatus $restoreTo,
        public array $history,
        public array $notes,
        public array $tags,
        public array $knownTags,
        public ?Cv $cv = null,
        public ?KeptAd $keptAd = null,
    ) {}

    public function status(): JobStatus
    {
        return $this->state->status ?? JobStatus::New;
    }

    /**
     * @return array{
     *     status: string,
     *     statusLabel: string,
     *     isTouched: bool,
     *     isApplied: bool,
     *     savedAt: string|null,
     *     appliedAt: string|null,
     *     dismissedAt: string|null,
     *     archivedAt: string|null,
     *     appliedListingId: string|null,
     *     followUpOn: string|null,
     *     nextAction: string|null,
     *     cv: array{id: string, name: string}|null,
     *     keptAd: array<string, mixed>|null,
     *     moves: list<array{status: string, label: string}>,
     *     restoreTo: array{status: string, label: string}|null,
     *     events: list<array{id: string, from: string, fromLabel: string, to: string, toLabel: string, origin: string, reason: string|null, occurredAt: string}>,
     *     notes: list<array{id: string, body: string, createdAt: string}>,
     *     tags: list<array{id: string, name: string}>,
     *     knownTags: list<string>
     * }
     */
    public function toArray(): array
    {
        $status = $this->status();

        return [
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'isTouched' => $this->state !== null,
            'isApplied' => $this->state?->hasApplied() ?? false,
            'savedAt' => self::time($this->state?->savedAt),
            'appliedAt' => self::time($this->state?->appliedAt),
            'dismissedAt' => self::time($this->state?->dismissedAt),
            'archivedAt' => self::time($this->state?->archivedAt),
            'appliedListingId' => $this->state?->appliedListingId,
            'followUpOn' => $this->state?->followUpOn?->format('Y-m-d'),
            'nextAction' => $this->state?->nextAction,
            'cv' => $this->cv === null ? null : ['id' => $this->cv->id, 'name' => $this->cv->name],
            'keptAd' => $this->keptAd?->toArray(),
            'moves' => array_map(static fn (JobStatus $target): array => ['status' => $target->value, 'label' => $target->label()], $status->allowedTargets()),
            'restoreTo' => $this->restoreTo === null ? null : ['status' => $this->restoreTo->value, 'label' => $this->restoreTo->label()],
            'events' => array_map(static fn (JobStateChange $change): array => [
                'id' => $change->id,
                'from' => $change->from->value,
                'fromLabel' => $change->from->label(),
                'to' => $change->to->value,
                'toLabel' => $change->to->label(),
                'origin' => $change->origin->value,
                'reason' => $change->reason,
                'occurredAt' => $change->occurredAt->format(DATE_ATOM),
            ], $this->history),
            'notes' => array_map(static fn (JobNote $note): array => [
                'id' => $note->id,
                'body' => $note->body,
                'createdAt' => $note->createdAt->format(DATE_ATOM),
            ], $this->notes),
            'tags' => array_map(static fn (JobTag $tag): array => ['id' => $tag->id, 'name' => $tag->name], $this->tags),
            'knownTags' => $this->knownTags,
        ];
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->format(DATE_ATOM);
    }
}
