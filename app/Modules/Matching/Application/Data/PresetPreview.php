<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\PresetConfiguration;
use DateTimeImmutable;

/**
 * What a preset configuration would do to the listings stored right now,
 * without having done it. `exclusionsByReason` counts each hard-failure reason
 * code once per excluded listing, so a listing that fails two rules is counted
 * under both and the sum can exceed `excludedCount`.
 *
 * The alert estimate counts listings that would pass the notification
 * threshold; `alertsLastSevenDays` narrows it to those first seen in the week
 * before the evaluation, which is the volume the owner would have received.
 */
final readonly class PresetPreview
{
    /**
     * @param  array<string, int>  $exclusionsByReason  reason code => listings, most common first
     * @param  list<PreviewSample>  $includedSamples  best score first
     * @param  list<PreviewSample>  $excludedSamples  closest to eligible first
     */
    public function __construct(
        public PresetConfiguration $configuration,
        public DateTimeImmutable $evaluatedAt,
        public int $evaluatedCount,
        public int $eligibleCount,
        public int $excludedCount,
        public int $alertEligibleCount,
        public int $alertsLastSevenDays,
        public array $exclusionsByReason,
        public array $includedSamples,
        public array $excludedSamples,
    ) {}

    public function hasNoMatches(): bool
    {
        return $this->eligibleCount === 0;
    }
}
