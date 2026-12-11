<?php

namespace App\Modules\Listings\Application\Data;

use DateTimeImmutable;

/**
 * The part of a stored snapshot needed to decide whether new content differs
 * and to derive change events: its identity, hash and canonical payload.
 */
final readonly class StoredSnapshot
{
    /**
     * @param  array<string, mixed>  $canonicalContent
     */
    public function __construct(
        public string $id,
        public int $snapshotNumber,
        public string $contentHash,
        public string $hashVersion,
        public DateTimeImmutable $validFrom,
        public array $canonicalContent,
    ) {}
}
