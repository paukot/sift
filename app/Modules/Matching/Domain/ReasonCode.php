<?php

namespace App\Modules\Matching\Domain;

/**
 * The stable vocabulary of match explanations (docs/06, section 4). The values
 * are stored with evaluations and shown to the user, so they never change
 * meaning: a new meaning is a new code, and removing or repurposing one is a
 * matcher version change.
 */
enum ReasonCode: string
{
    case SourceNotAllowed = 'SOURCE_NOT_ALLOWED';
    case TitleExcludedPhrase = 'TITLE_EXCLUDED_PHRASE';
    case TitleRoleMatch = 'TITLE_ROLE_MATCH';
    case RoleMatch = 'ROLE_MATCH';
    case RoleMismatch = 'ROLE_MISMATCH';
    case RequiredSkillMatch = 'REQUIRED_SKILL_MATCH';
    case RequiredSkillMissing = 'REQUIRED_SKILL_MISSING';
    case RequiredSkillOptionalOnly = 'REQUIRED_SKILL_OPTIONAL_ONLY';
    case PreferredSkillMatch = 'PREFERRED_SKILL_MATCH';
    case StackFit = 'STACK_FIT';
    case ExcludedSkillRequired = 'EXCLUDED_SKILL_REQUIRED';
    case ExcludedSkillMentioned = 'EXCLUDED_SKILL_MENTIONED';
    case SeniorityMatch = 'SENIORITY_MATCH';
    case SeniorityMismatch = 'SENIORITY_MISMATCH';
    case SeniorityUnknownAllowed = 'SENIORITY_UNKNOWN_ALLOWED';
    case SeniorityUnknownPenalized = 'SENIORITY_UNKNOWN_PENALIZED';
    case SeniorityUnknownRejected = 'SENIORITY_UNKNOWN_REJECTED';
    case WorkModeMatch = 'WORK_MODE_MATCH';
    case WorkModeMismatch = 'WORK_MODE_MISMATCH';
    case WorkModeUnknownAllowed = 'WORK_MODE_UNKNOWN_ALLOWED';
    case WorkModeUnknownPenalized = 'WORK_MODE_UNKNOWN_PENALIZED';
    case WorkModeUnknownRejected = 'WORK_MODE_UNKNOWN_REJECTED';
    case OfficeFrequencyOk = 'OFFICE_FREQUENCY_OK';
    case OfficeFrequencyTooHigh = 'OFFICE_FREQUENCY_TOO_HIGH';
    case OfficeFrequencyUnknownAllowed = 'OFFICE_FREQUENCY_UNKNOWN_ALLOWED';
    case OfficeFrequencyUnknownPenalized = 'OFFICE_FREQUENCY_UNKNOWN_PENALIZED';
    case OfficeFrequencyUnknownRejected = 'OFFICE_FREQUENCY_UNKNOWN_REJECTED';
    case CountryMatch = 'COUNTRY_MATCH';
    case CountryMismatch = 'COUNTRY_MISMATCH';
    case LocationUnknownAllowed = 'LOCATION_UNKNOWN_ALLOWED';
    case LocationUnknownPenalized = 'LOCATION_UNKNOWN_PENALIZED';
    case LocationUnknownRejected = 'LOCATION_UNKNOWN_REJECTED';
    case ContractMatch = 'CONTRACT_MATCH';
    case ContractMismatch = 'CONTRACT_MISMATCH';
    case ContractUnknownAllowed = 'CONTRACT_UNKNOWN_ALLOWED';
    case ContractUnknownPenalized = 'CONTRACT_UNKNOWN_PENALIZED';
    case ContractUnknownRejected = 'CONTRACT_UNKNOWN_REJECTED';
    case SalaryComparableAboveMinimum = 'SALARY_COMPARABLE_ABOVE_MINIMUM';
    case SalaryBelowMinimum = 'SALARY_BELOW_MINIMUM';
    case SalaryKnownNoFloor = 'SALARY_KNOWN_NO_FLOOR';
    case SalaryIncomparable = 'SALARY_INCOMPARABLE';
    case SalaryUnknownAllowed = 'SALARY_UNKNOWN_ALLOWED';
    case SalaryUnknownPenalized = 'SALARY_UNKNOWN_PENALIZED';
    case SalaryUnknownRejected = 'SALARY_UNKNOWN_REJECTED';
    case SalaryNotConsidered = 'SALARY_NOT_CONSIDERED';
    case LanguageMatch = 'LANGUAGE_MATCH';
    case RequiredLanguageMissing = 'REQUIRED_LANGUAGE_MISSING';
    case EmployerBlocked = 'EMPLOYER_BLOCKED';
    case EmployerNotAllowed = 'EMPLOYER_NOT_ALLOWED';
    case AgencyPenalized = 'AGENCY_PENALIZED';
    case AgencyRejected = 'AGENCY_REJECTED';
    case ListingTooOld = 'LISTING_TOO_OLD';
    case FreshnessFromPublication = 'FRESHNESS_FROM_PUBLICATION';
    case FreshnessFromFirstSeen = 'FRESHNESS_FROM_FIRST_SEEN';
    case ScoreBelowThreshold = 'SCORE_BELOW_THRESHOLD';
}
