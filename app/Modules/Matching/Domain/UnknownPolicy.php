<?php

namespace App\Modules\Matching\Domain;

/**
 * What the matcher does when a material field of a listing is unknown
 * (docs/06, section 4). Unknown data is never a silent match: every unknown
 * field has exactly one of these three policies.
 */
enum UnknownPolicy: string
{
    /** Eligible, and the component receives no penalty unless it says so. */
    case Allow = 'allow';

    /** Eligible, and the component receives a configured reduced score. */
    case Penalize = 'penalize';

    /** Ineligible. */
    case Reject = 'reject';
}
