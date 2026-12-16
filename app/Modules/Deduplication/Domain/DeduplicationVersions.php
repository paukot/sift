<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Versions of the deduplication rules, stored with every membership, candidate
 * and blocking key so a rule change can be told apart from history.
 */
final class DeduplicationVersions
{
    /** Exact source identity: one listing, one vacancy. */
    public const EXACT = 'exact-1';

    /** Cross-source blocking keys (docs/06, section 8). */
    public const BLOCKING = 'blocking-1';

    /** Cross-source pair similarity scoring (docs/06, section 8). */
    public const SIMILARITY = 'similarity-1';

    /** Manual cluster split/merge decision. */
    public const MANUAL = 'manual-1';

    /** The representative selection order of docs/06, section 8. */
    public const REPRESENTATIVE = 'representative-1';
}
