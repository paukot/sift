<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeImmutable;

final readonly class BlockedEmployer
{
    public function __construct(
        public string $id,
        public ?string $employerId,
        public string $displayName,
        public ?string $reason,
        public DateTimeImmutable $blockedAt,
    ) {}
}
