<?php

namespace App\Modules\Workflow\Domain;

use DateTimeImmutable;

/**
 * One application the user entered by hand.
 */
final readonly class ExternalApplication
{
    public function __construct(
        public string $id,
        public string $userId,
        public ExternalApplicationDetails $details,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function changedTo(ExternalApplicationDetails $details, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->userId, $details, $this->createdAt, $at);
    }
}
