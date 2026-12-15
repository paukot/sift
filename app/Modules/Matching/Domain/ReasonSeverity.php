<?php

namespace App\Modules\Matching\Domain;

/**
 * What a reason did to the result. A hard failure makes the listing ineligible;
 * a penalty lowered a component or the total; a match and a note only explain.
 */
enum ReasonSeverity: string
{
    case HardFailure = 'hard_failure';
    case Penalty = 'penalty';
    case Match = 'match';
    case Note = 'note';
}
