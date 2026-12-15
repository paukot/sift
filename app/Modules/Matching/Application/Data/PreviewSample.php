<?php

namespace App\Modules\Matching\Application\Data;

use App\Modules\Matching\Domain\EvaluationResult;
use DateTimeImmutable;

/**
 * One listing in a preset preview, with the result that explains why it is in
 * or out. Nothing here is stored.
 */
final readonly class PreviewSample
{
    public function __construct(
        public string $listingId,
        public string $title,
        public ?string $employerName,
        public string $sourceCode,
        public DateTimeImmutable $firstSeenAt,
        public EvaluationResult $result,
    ) {}
}
