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
    /**
     * The eligibility rules and the reason-code vocabulary.
     *
     * matcher-2: a listing open to several seniority levels or work modes
     * matches when any of them is wanted.
     * matcher-3: unknown office days follow the preset's own `officeFrequency`
     * policy instead of its work mode policy, and the office days a board
     * states are compared; a preset may leave salary out (`considerSalary`),
     * which turns off every salary rule. History is never rewritten:
     * activating a preset version recalculates it, and after a deploy
     * `presets:recalculate` recalculates every active version once.
     */
    public const MATCHER = 'matcher-3';

    /**
     * The scoring formulas, bands, rounding and the stable ordering.
     *
     * ranking-2: when a listing marks skills as required, the skills component
     * also scores how much of that required stack the preset knows (STACK_FIT:
     * required 600, preferred 200, stack 200, renormalised over the parts
     * present). A listing without required-level skills keeps the ranking-1
     * formula. Recalculation as for the matcher.
     */
    public const RANKING = 'ranking-2';

    /**
     * The fetch-backlog relevance of a discovery reference (ReferenceRelevance).
     * It only orders fetches, so a change needs no recalculation: the backlog
     * picks the new scores up at the next discovery.
     */
    public const RELEVANCE = 'relevance-1';

    /** The shape and content rules of the cluster_feed_items projection. */
    public const FEED_PROJECTION = 'feed-4';

    /**
     * The exchange-rate and conversion model used when comparing money. No
     * conversion is enabled: amounts are compared only in their own currency,
     * period and tax basis. It is part of an evaluation's identity, so enabling
     * a model later cannot collide with an evaluation made without one.
     */
    public const CONVERSION = 'none';

    /**
     * The period-only conversion a preset may opt into (`salaryConversion:
     * "period"`, SalaryPeriodConversion): hourly, daily and yearly pay compared
     * as monthly. It replaces CONVERSION in the identity of that preset's
     * evaluations.
     */
    public const PERIOD_CONVERSION = 'period-1';

    /**
     * The shape of the preset configuration document. Schema 2 adds the
     * `officeFrequency` unknown policy; a schema 1 document is upgraded on
     * parse (see PresetConfigurationParser), so stored versions keep parsing.
     */
    public const CONFIGURATION_SCHEMA = 2;
}
