<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Canonical unordered pair of two distinct source listings (`leftListingId < rightListingId`).
 * Ensures (A, B) and (B, A) resolve to a single identity.
 */
final readonly class ListingPair
{
    private function __construct(
        public string $leftListingId,
        public string $rightListingId,
    ) {}

    public static function of(string $firstListingId, string $secondListingId): self
    {
        $a = strtolower(trim($firstListingId));
        $b = strtolower(trim($secondListingId));

        if ($a === '' || $b === '') {
            throw new InvalidListingPair('Listing ids in a pair cannot be empty.');
        }

        if ($a === $b) {
            throw new InvalidListingPair('A listing cannot be paired with itself.');
        }

        return strcmp($a, $b) < 0
            ? new self($a, $b)
            : new self($b, $a);
    }

    public function other(string $listingId): ?string
    {
        $normalized = strtolower(trim($listingId));

        return match ($normalized) {
            $this->leftListingId => $this->rightListingId,
            $this->rightListingId => $this->leftListingId,
            default => null,
        };
    }

    public function equals(self $other): bool
    {
        return $this->leftListingId === $other->leftListingId
            && $this->rightListingId === $other->rightListingId;
    }
}
