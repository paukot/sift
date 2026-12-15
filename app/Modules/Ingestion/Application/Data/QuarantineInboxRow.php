<?php

namespace App\Modules\Ingestion\Application\Data;

final readonly class QuarantineInboxRow
{
    public function __construct(
        public QuarantinedItem $item,
        public string $sourceCode,
        public string $sourceName,
    ) {}
}
