<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Fixed-order similarity signals (weights sum to 100, docs/06 section 8).
 */
enum SimilaritySignalCode: string
{
    case EmployerIdentity = 'employer_identity';
    case TitleRole = 'title_role';
    case DescriptionFingerprint = 'description_fingerprint';
    case LocationWorkMode = 'location_work_mode';
    case SalaryContract = 'salary_contract';
    case PublicationProximity = 'publication_proximity';

    public function maxScore(): int
    {
        return match ($this) {
            self::EmployerIdentity => 30,
            self::TitleRole => 25,
            self::DescriptionFingerprint => 20,
            self::LocationWorkMode => 10,
            self::SalaryContract => 10,
            self::PublicationProximity => 5,
        };
    }
}
