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
    /** The eligibility rules and the reason-code vocabulary. matcher-2: a listing open to several seniority levels or work modes matches when any of them is wanted. */
    public const MATCHER = 'matcher-2';

    /** The scoring formulas, bands, rounding and the stable ordering. */
    public const RANKING = 'ranking-1';

    /** The shape and content rules of the cluster_feed_items projection. */
    public const FEED_PROJECTION = 'feed-4';

    /**
     * The exchange-rate and conversion model used when comparing money. No
     * conversion is enabled: amounts are compared only in their own currency,
     * period and tax basis. It is part of an evaluation's identity, so enabling
     * a model later cannot collide with an evaluation made without one.
     */
    public const CONVERSION = 'none';

    /** The shape of the preset configuration document. */
    public const CONFIGURATION_SCHEMA = 1;
}
