<?php

namespace App\Modules\Summaries\Application\Data;

use DateTimeImmutable;

/**
 * A validated summary with its provenance.
 */
final readonly class StoredSummary
{
    /**
     * @param  array<string, mixed>  $output  valid against the schema version
     */
    public function __construct(
        public string $snapshotId,
        public array $output,
        public string $provider,
        public string $model,
        public string $promptVersion,
        public int $schemaVersion,
        public string $inputHash,
        public DateTimeImmutable $generatedAt,
    ) {}
}
