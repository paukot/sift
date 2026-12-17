<?php

namespace App\Modules\Listings\Domain;

/**
 * The columns the listing inspection table can be ordered by. Published is the publication time, or the last sighting when the board reports none. The value is the
 * `sort` query parameter.
 */
enum ListingSortKey: string
{
    case Title = 'title';
    case Source = 'source';
    case Status = 'status';
    case Salary = 'salary';
    case Published = 'published';
    case LastSeen = 'last_seen';
}
