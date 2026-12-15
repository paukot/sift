<?php

namespace App\Modules\Ingestion\Application\Data;

use DateTimeImmutable;
use SensitiveParameter;

final readonly class RawArtifactInput
{
    public function __construct(
        public string $sourceId,
        public string $sourceCode,
        public string $runId,
        public ?string $externalId,
        public string $url,
        #[SensitiveParameter]
        public ?string $rawBody,
        public ?int $httpStatus,
        public ?string $contentType,
        public DateTimeImmutable $retrievedAt,
    ) {}
}
