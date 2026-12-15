<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\PresetConfiguration;
use DateTimeImmutable;

/**
 * A preset version row to insert. The hash is computed from the configuration
 * by the creating service, never supplied by a caller.
 */
final readonly class NewPresetVersion
{
    public function __construct(
        public string $id,
        public string $presetId,
        public int $version,
        public PresetConfiguration $configuration,
        public string $matcherVersion,
        public string $rankingVersion,
        public string $createdBy,
        public DateTimeImmutable $createdAt,
    ) {}
}
