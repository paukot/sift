<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * A preset as the application sees it. The configuration lives on its versions.
 */
final readonly class PresetSummary
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $ownerUserId,
        public string $name,
        public ?string $description,
        public bool $enabled,
        public int $priority,
        public ?string $activeVersionId,
        public ?string $templateCode = null,
        public ?DateTimeImmutable $archivedAt = null,
    ) {}

    public function isArchived(): bool
    {
        return $this->archivedAt !== null;
    }
}
