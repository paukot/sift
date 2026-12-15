<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ChangeField;
use App\Modules\Listings\Domain\ChangeMateriality;
use DateTimeImmutable;

final readonly class ChangeEventDetail
{
    public function __construct(
        public string $id,
        public ?string $oldSnapshotId,
        public string $newSnapshotId,
        public ChangeField $fieldCode,
        public mixed $oldValue,
        public mixed $newValue,
        public ChangeMateriality $materiality,
        public DateTimeImmutable $detectedAt,
    ) {}
}
