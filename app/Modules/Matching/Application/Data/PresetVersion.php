<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\PresetConfiguration;
use DateTimeImmutable;

/**
 * One immutable version of a preset. `activatedAt` is the first activation and
 * stays set after a later rollback to another version.
 */
final readonly class PresetVersion
{
    public function __construct(
        public string $id,
        public string $presetId,
        public int $version,
        public PresetConfiguration $configuration,
        public string $configurationHash,
        public string $matcherVersion,
        public string $rankingVersion,
        public string $createdBy,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $activatedAt,
    ) {}
}
