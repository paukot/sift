<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Blocking key families for candidate generation (docs/06, section 8).
 */
enum BlockingKeyKind: string
{
    case EmployerTitle = 'emp_title';
    case EmployerRoleLocation = 'emp_role_loc';
    case EmployerTechWindowA = 'emp_tech_win_a';
    case EmployerTechWindowB = 'emp_tech_win_b';
    case DescriptionFingerprint = 'desc_fp';
    case DomainSalaryA = 'domain_sal_a';
    case DomainSalaryB = 'domain_sal_b';
}
