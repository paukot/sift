<?php

namespace App\Modules\Listings\Domain;

enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
