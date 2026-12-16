<?php

namespace App\Modules\Summaries\Application\Data;

final readonly class NewSummaryJob
{
    public function __construct(
        public string $listingId,
        public string $snapshotId,
        public string $provider,
        public string $model,
        public string $promptVersion,
        public int $schemaVersion,
        public int $policyVersion,
        public string $language,
        public string $inputHash,
        public string $cacheKey,
    ) {}
}
