<?php

namespace App\Modules\Taxonomy\Domain;

enum AliasLanguage: string
{
    case Polish = 'pl';
    case English = 'en';
    case Any = 'any';
}
