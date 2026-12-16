<?php

namespace App\Modules\Deduplication\Domain;

final readonly class BlockingKey
{
    public function __construct(
        public BlockingKeyKind $kind,
        public string $hash,
    ) {}
}
