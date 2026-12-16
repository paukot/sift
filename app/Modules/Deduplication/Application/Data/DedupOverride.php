<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use DateTimeImmutable;

final readonly class DedupOverride
{
    /**
     * @param  array<string, mixed>  $priorEvidence
     */
    public function __construct(
        public string $id,
        public string $userId,
        public ListingPair $pair,
        public OverrideKind $kind,
        public string $reason,
        public array $priorEvidence,
        public ?DateTimeImmutable $supersededAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
