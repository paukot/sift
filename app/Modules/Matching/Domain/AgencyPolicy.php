<?php

namespace App\Modules\Matching\Domain;

/**
 * How a listing published by a recruitment agency is treated (docs/06,
 * section 4). The named employer of such a listing may be the recruiter and
 * not the hiring company, so the choice is explicit.
 */
enum AgencyPolicy: string
{
    case Allow = 'allow';
    case Penalize = 'penalize';
    case Reject = 'reject';
}
