<?php

namespace App\Modules\Taxonomy\Domain;

/**
 * The kind of field a label comes from. An alias that carries a context only
 * applies to labels of that context: "ts" is TypeScript in a technology field
 * and nothing in a job title.
 */
enum MatchContext: string
{
    case Title = 'title';
    case BoardCategory = 'board_category';
    case SeniorityLabel = 'seniority_label';
    case WorkModeLabel = 'work_mode_label';
    case ContractLabel = 'contract_label';
    case TechnologyField = 'technology_field';
    case LocationText = 'location_text';
}
