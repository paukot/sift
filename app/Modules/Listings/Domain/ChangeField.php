<?php

namespace App\Modules\Listings\Domain;

/**
 * The field codes of listing_change_events and their materiality. Salary,
 * title, seniority, work mode, office days, locations, contract and technologies are
 * material because they can change whether a listing still fits a search; the
 * rest are minor. `languages` and `description` are additions to the field
 * list of the task plan, both minor.
 */
enum ChangeField: string
{
    case Title = 'title';
    case Employer = 'employer';
    case Role = 'role';
    case Seniority = 'seniority';
    case WorkMode = 'work_mode';
    case OfficeDays = 'office_days';
    case Locations = 'locations';
    case Contract = 'contract';
    case Salary = 'salary';
    case Technologies = 'technologies';
    case Languages = 'languages';
    case Description = 'description';
    case PublishedAt = 'published_at';
    case ExpiresAt = 'expires_at';

    public function materiality(): ChangeMateriality
    {
        return match ($this) {
            self::Salary, self::Title, self::Seniority, self::WorkMode, self::OfficeDays,
            self::Locations, self::Contract, self::Technologies => ChangeMateriality::Material,
            default => ChangeMateriality::Minor,
        };
    }

    /**
     * The key of this field in the canonical content payload.
     */
    public function contentKey(): string
    {
        return match ($this) {
            self::Contract => 'contracts',
            self::Salary => 'salaries',
            self::OfficeDays => 'office_days_per_week',
            self::Description => 'description_hash',
            default => $this->value,
        };
    }
}
