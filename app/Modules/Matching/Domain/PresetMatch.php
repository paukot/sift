<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * One eligible, current evaluation of a listing against a preset's active
 * version, as the feed projection compares them. A lower `presetPriority` is a
 * higher precedence.
 */
final readonly class PresetMatch
{
    public function __construct(
        public string $evaluationId,
        public string $listingId,
        public string $presetId,
        public string $presetVersionId,
        public string $presetName,
        public int $presetPriority,
        public int $score,
        public DateTimeImmutable $evaluatedAt,
    ) {}
}
