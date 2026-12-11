<?php

namespace App\Modules\Sources\Application\Data;

use DateTimeImmutable;

final readonly class NormalizationContext
{
    public function __construct(
        public string $sourceCode,
        public int $policyVersion,
        public string $parserVersion,
        public DateTimeImmutable $normalizedAt,
        public bool $mayKeepDescription = false,
    ) {}
}
