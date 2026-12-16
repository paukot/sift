<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\BlockingKeyKind;

final readonly class SkippedBlock
{
    public function __construct(
        public BlockingKeyKind $kind,
        public string $keyHash,
        public int $blockSize,
        public string $reason = 'block_too_large',
    ) {}
}
