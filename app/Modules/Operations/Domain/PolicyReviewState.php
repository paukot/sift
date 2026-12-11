<?php

namespace App\Modules\Operations\Domain;

use DateTimeInterface;

/**
 * Whether the policy review is still current. A missing review date counts as
 * expired, the same way the policy gate treats it.
 */
enum PolicyReviewState: string
{
    case Current = 'current';
    case DueSoon = 'due_soon';
    case Expired = 'expired';

    private const WARNING_DAYS = 14;

    public static function at(?DateTimeInterface $nextReviewAt, DateTimeInterface $now): self
    {
        if ($nextReviewAt === null || $nextReviewAt <= $now) {
            return self::Expired;
        }

        $secondsLeft = $nextReviewAt->getTimestamp() - $now->getTimestamp();

        return $secondsLeft <= self::WARNING_DAYS * 86400 ? self::DueSoon : self::Current;
    }
}
