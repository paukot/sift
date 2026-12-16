<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * A vacancy of the user's feed that looks like the one being entered by hand.
 */
final readonly class LookalikeVacancy
{
    public function __construct(
        public string $clusterId,
        public string $title,
        public string $company,
    ) {}
}
