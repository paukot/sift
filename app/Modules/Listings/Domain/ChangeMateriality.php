<?php

namespace App\Modules\Listings\Domain;

enum ChangeMateriality: string
{
    case Material = 'material';
    case Minor = 'minor';
}
