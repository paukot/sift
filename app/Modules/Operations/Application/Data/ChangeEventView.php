<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class ChangeEventView
{
    public function __construct(
        public string $id,
        public ?string $oldSnapshotId,
        public string $newSnapshotId,
        public string $fieldCode,
        public mixed $oldValue,
        public mixed $newValue,
        public string $materiality,
        public DateTimeImmutable $detectedAt,
    ) {}
}
