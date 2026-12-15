<?php

namespace App\Modules\Operations\Application\Data;

final readonly class SnapshotTermView
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $termId,
        public string $code,
        public string $displayName,
        public string $relation,
        public string $requirement,
        public int $confidence,
        public array $evidence,
    ) {}
}
