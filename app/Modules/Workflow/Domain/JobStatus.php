<?php

namespace App\Modules\Workflow\Domain;

/**
 * Where a vacancy stands in the user's own search (docs/01, section 2).
 *
 * The statuses are private to the user and never copied onto a listing or a
 * cluster. `New` is the status of a vacancy the user has not touched, so it has
 * no stored state until something happens to it. `Dismissed` and `Archived` are
 * holding states: nothing moves out of them except a restore, which returns the
 * vacancy to the status it had before.
 */
enum JobStatus: string
{
    case New = 'new';
    case Seen = 'seen';
    case Saved = 'saved';
    case Shortlisted = 'shortlisted';
    case Applied = 'applied';
    case Interviewing = 'interviewing';
    case Offer = 'offer';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Dismissed = 'dismissed';
    case Archived = 'archived';

    /**
     * The statuses a vacancy in this status can be moved to by hand. Restoring
     * out of a holding state is a separate operation, not a transition.
     *
     * @return list<self>
     */
    public function allowedTargets(): array
    {
        return match ($this) {
            self::New => [self::Seen, self::Saved, self::Shortlisted, self::Applied, self::Dismissed, self::Archived],
            self::Seen => [self::Saved, self::Shortlisted, self::Applied, self::Dismissed, self::Archived],
            self::Saved => [self::Shortlisted, self::Applied, self::Dismissed, self::Archived],
            self::Shortlisted => [self::Applied, self::Dismissed, self::Archived],
            self::Applied => [self::Interviewing, self::Offer, self::Rejected, self::Withdrawn, self::Archived],
            self::Interviewing => [self::Offer, self::Rejected, self::Withdrawn, self::Archived],
            self::Offer => [self::Rejected, self::Withdrawn, self::Archived],
            self::Rejected, self::Withdrawn => [self::Archived],
            self::Dismissed, self::Archived => [],
        };
    }

    /**
     * The statuses of a vacancy the user applied to and still follows.
     *
     * @return list<self>
     */
    public static function applicationStages(): array
    {
        return [self::Applied, self::Interviewing, self::Offer, self::Rejected, self::Withdrawn];
    }

    /**
     * The stages in which an application is still waiting for an answer.
     *
     * @return list<self>
     */
    public static function liveStages(): array
    {
        return [self::Applied, self::Interviewing, self::Offer];
    }

    /**
     * The statuses in which a follow-up is no longer of use.
     *
     * @return list<string>
     */
    public static function withoutFollowUp(): array
    {
        return [...self::hiddenByDefault(), self::Rejected->value, self::Withdrawn->value];
    }

    /**
     * Whether the user has applied to a vacancy in this status and still follows it.
     */
    public function isApplicationStage(): bool
    {
        return in_array($this, self::applicationStages(), true);
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->allowedTargets(), true);
    }

    /**
     * Whether a move into this status can be taken back. An application stage
     * cannot: it records something that happened outside Sift.
     */
    public function isUndoable(): bool
    {
        return $this !== self::New && ! $this->isApplicationStage();
    }

    /**
     * Dismissed and archived vacancies: out of the way, but restorable.
     */
    public function isHolding(): bool
    {
        return $this === self::Dismissed || $this === self::Archived;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The statuses the feed leaves out unless the user asks for them.
     *
     * @return list<string>
     */
    public static function hiddenByDefault(): array
    {
        return [self::Dismissed->value, self::Archived->value];
    }
}
