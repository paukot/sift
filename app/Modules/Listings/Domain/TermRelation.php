<?php

namespace App\Modules\Listings\Domain;

/**
 * How a taxonomy term relates to a snapshot (snapshot_terms.relation).
 */
enum TermRelation: string
{
    case Role = 'role';
    case Skill = 'skill';
    case Seniority = 'seniority';
    case Language = 'language';
    case Location = 'location';
    case Contract = 'contract';
}
