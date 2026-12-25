<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeImmutable;

/**
 * A text the user pastes into application forms, such as their notice period.
 */
final readonly class SavedAnswer
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $label,
        public string $body,
        public DateTimeImmutable $createdAt,
    ) {}
}
