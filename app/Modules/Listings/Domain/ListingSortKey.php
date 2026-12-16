<?php

namespace App\Modules\Listings\Domain;

/**
 * The columns the listing inspection table can be ordered by. The value is the
 * `sort` query parameter.
 */
enum ListingSortKey: string
{
    case Title = 'title';
    case Employer = 'employer';
    case Source = 'source';
    case Status = 'status';
    case Salary = 'salary';
    case FirstSeen = 'first_seen';
    case LastSeen = 'last_seen';
}
