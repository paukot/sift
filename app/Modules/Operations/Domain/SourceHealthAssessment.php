<?php

namespace App\Modules\Operations\Domain;

/**
 * A health state with the one-line reason the page shows next to it.
 */
final readonly class SourceHealthAssessment
{
    public function __construct(
        public SourceHealthState $state,
        public string $reason,
    ) {}
}
