<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * One application on the applications page, whether it came from a Sift vacancy
 * or was entered by hand. Dates are Y-m-d.
 */
final readonly class ApplicationRow
{
    public const SIFT = 'sift';

    public const MANUAL = 'manual';

    /** The stages an application can be at, in the order they are sorted by. */
    public const STAGES = ['applied', 'interviewing', 'offer', 'rejected', 'withdrawn'];

    /**
     * The stages in which an application is still open, so a follow-up that has passed is overdue.
     */
    public const LIVE_STAGES = ['applied', 'interviewing', 'offer'];

    /**
     * @param  'sift'|'manual'  $kind
     * @param  string  $id  the cluster id of a Sift application, the entry id of a manual one
     * @param  string|null  $url  where the user can read the vacancy, for a manual entry
     * @param  string|null  $channel  the board applied through, or what the user typed
     * @param  string|null  $note  the latest note of a Sift vacancy, the notes of a manual entry
     * @param  list<string>  $moves  the other stages this application can be moved to
     * @param  int|null  $quietDays  days since the last news of an application still under way
     * @param  string|null  $cvId  the CV it was sent with
     */
    public function __construct(
        public string $kind,
        public string $id,
        public string $title,
        public ?string $company,
        public ?string $url,
        public ?string $appliedOn,
        public string $stage,
        public ?string $followUpOn,
        public ?string $nextAction,
        public ?string $channel,
        public ?string $note,
        public array $moves,
        public ?int $quietDays = null,
        public ?string $cvId = null,
        public ?string $cvName = null,
    ) {}
}
