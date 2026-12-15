<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeImmutable;

final readonly class JobNote
{
    public function __construct(
        public string $id,
        public string $clusterId,
        public string $body,
        public DateTimeImmutable $createdAt,
    ) {}
}
