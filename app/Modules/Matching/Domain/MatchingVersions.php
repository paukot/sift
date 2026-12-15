<?php

namespace App\Modules\Matching\Domain;

/**
 * Versions of the deterministic matching rules (docs/11, section 5). They are
 * stored with every preset version and every evaluation. A behaviour change
 * increments the relevant constant and states whether history must be
 * recalculated; history itself is never rewritten.
 */
final class MatchingVersions
{
    /** The eligibility rules and the reason-code vocabulary. */
    public const MATCHER = 'matcher-1';

    /** The scoring formulas, bands, rounding and the stable ordering. */
    public const RANKING = 'ranking-1';

    /** The shape of the preset configuration document. */
    public const CONFIGURATION_SCHEMA = 1;
}
