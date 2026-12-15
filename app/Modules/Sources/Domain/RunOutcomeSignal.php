<?php

namespace App\Modules\Sources\Domain;

final readonly class RunOutcomeSignal
{
    public function __construct(
        public bool $accessBlocked,
        public bool $failed,
        public bool $succeeded,
        public bool $cancelled,
        public int $discoveredCount = 0,
        public int $evaluatedCount = 0,
        public int $parseOrInvalidCount = 0,
    ) {}
}
