<?php

namespace App\Modules\Sources\Application\Data;

/**
 * Full dry-run outcome of `sources:probe` without any database writes.
 */
final readonly class ProbeResult
{
    /**
     * @param  list<ProbeItem>  $items
     */
    public function __construct(
        public string $sourceCode,
        public ?int $policyVersion,
        public bool $allowed,
        public ?string $refusalReason = null,
        public ?string $refusalDetail = null,
        public int $requests = 0,
        public int $bytes = 0,
        public int $discoveredCount = 0,
        public int $inScopeCount = 0,
        public array $items = [],
        public ?string $failureCategory = null,
        public ?string $failureDetail = null,
    ) {}
}
