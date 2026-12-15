<?php

namespace App\Modules\Listings\Application\Data;

use DateTimeImmutable;

final readonly class SnapshotHistoryItem
{
    /**
     * @param  list<ChangeEventDetail>  $changes
     */
    public function __construct(
        public string $id,
        public int $snapshotNumber,
        public DateTimeImmutable $observedAt,
        public DateTimeImmutable $validFrom,
        public ?DateTimeImmutable $validTo,
        public string $adapterVersion,
        public string $parserVersion,
        public string $normalizerVersion,
        public string $dictionaryVersion,
        public string $hashVersion,
        public int $policyVersion,
        public string $contentHash,
        public string $shortContentHash,
        public string $title,
        public bool $isCurrent,
        public array $changes,
    ) {}
}
