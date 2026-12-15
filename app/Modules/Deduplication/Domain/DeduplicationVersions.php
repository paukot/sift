<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Versions of the deduplication rules, stored with every membership so a rule
 * change can be told apart from history.
 */
final class DeduplicationVersions
{
    /** Exact source identity: one listing, one vacancy. */
    public const EXACT = 'exact-1';

    /** The representative selection order of docs/06, section 8. */
    public const REPRESENTATIVE = 'representative-1';
}
