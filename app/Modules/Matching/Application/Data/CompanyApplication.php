<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * One application of the user to a company, followed on a vacancy or, without
 * a cluster id, entered by hand.
 */
final readonly class CompanyApplication
{
    public function __construct(
        public ?string $clusterId,
        public string $title,
        public ?DateTimeImmutable $appliedOn,
        public string $status,
    ) {}
}
