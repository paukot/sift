<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * The kinds of canonical term the taxonomy holds (docs/05, section 6).
 */
enum TaxonomyType: string
{
    case Role = 'role';
    case Technology = 'technology';
    case Seniority = 'seniority';
    case Contract = 'contract';
    case Language = 'language';
    case Location = 'location';
    case WorkMode = 'work_mode';
}
