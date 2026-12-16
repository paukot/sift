<?php

namespace App\Modules\Analytics\Domain;

/**
 * Version of the daily aggregation rules. Change it whenever a fact would be
 * counted differently: days built under another version are not shown, and the
 * next build recalculates them from source history (docs/08, section 5).
 */
final class FactsVersion
{
    public const CURRENT = 'facts-1';

    /** Source code of the rows that count across every source. */
    public const ALL_SOURCES = 'all';

    /** Value of a dimension the listing did not state. */
    public const UNKNOWN = 'unknown';
}
