<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Admin decision recorded on a review-band deduplication candidate.
 */
enum CandidateUserDecision: string
{
    case Same = 'same';
    case Different = 'different';
    case Skipped = 'skipped';
}
