<?php

namespace App\Modules\Listings\Domain;

/**
 * The outcome of one check of one listing. Only `present` and `absent` are
 * written by this module so far; the others are reserved for the detail fetch
 * and quarantine work, which record them without touching the lifecycle.
 */
enum ObservationResult: string
{
    case Present = 'present';
    case Absent = 'absent';
    case Blocked = 'blocked';
    case Malformed = 'malformed';
    case Unavailable = 'unavailable';
}
