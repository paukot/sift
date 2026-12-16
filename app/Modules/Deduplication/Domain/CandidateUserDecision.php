<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Owner decision recorded on a review-band deduplication candidate.
 */
enum CandidateUserDecision: string
{
    case Same = 'same';
    case Different = 'different';
    case Skipped = 'skipped';
}
