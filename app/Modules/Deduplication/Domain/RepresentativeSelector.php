<?php

namespace App\Modules\Deduplication\Domain;

use InvalidArgumentException;

/**
 * Picks the cluster representative deterministically (docs/06, section 8):
 *
 *  1. a live listing over an inactive one, an active one over a stale one;
 *  2. a known direct employer over an unknown one over a known agency;
 *  3. more complete canonical data;
 *  4. the newer material change;
 *  5. the configured source priority (lower number first);
 *  6. the smaller listing id, so a tie never depends on input order.
 */
final class RepresentativeSelector
{
    public const LIFECYCLE_ACTIVE = 2;

    public const LIFECYCLE_STALE = 1;

    public const LIFECYCLE_REMOVED = 0;

    public const EMPLOYER_DIRECT = 2;

    public const EMPLOYER_UNKNOWN = 1;

    public const EMPLOYER_AGENCY = 0;

    /**
     * @param  list<RepresentativeCandidate>  $candidates
     */
    public function select(array $candidates): string
    {
        if ($candidates === []) {
            throw new InvalidArgumentException('A cluster needs at least one member to have a representative.');
        }

        usort($candidates, static fn (RepresentativeCandidate $a, RepresentativeCandidate $b): int => $b->lifecycleRank <=> $a->lifecycleRank
            ?: $b->employerRank <=> $a->employerRank
            ?: $b->completeness <=> $a->completeness
            ?: $b->changedAt <=> $a->changedAt
            ?: $a->sourcePriority <=> $b->sourcePriority
            ?: strcmp($a->listingId, $b->listingId));

        return $candidates[0]->listingId;
    }
}
