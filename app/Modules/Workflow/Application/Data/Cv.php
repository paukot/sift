<?php

namespace App\Modules\Workflow\Application\Data;

use DateTimeImmutable;

/**
 * One version of a user's CV, without the file itself. A retired one is no
 * longer offered for new applications but stays on the ones it was sent with.
 */
final readonly class Cv
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $name,
        public ?string $note,
        public ?string $fileName,
        public ?int $fileSize,
        public ?DateTimeImmutable $lastUsedAt,
        public ?DateTimeImmutable $retiredAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
