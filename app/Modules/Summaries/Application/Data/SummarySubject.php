<?php

namespace App\Modules\Summaries\Application\Data;

use App\Modules\Summaries\Domain\SummaryBlocker;

/**
 * The outcome of gating one listing: either the minimized request to send, or
 * the reason nothing may be sent.
 */
final readonly class SummarySubject
{
    private function __construct(
        public string $listingId,
        public ?string $snapshotId,
        public ?SummaryRequest $request,
        public ?SummaryBlocker $blocker,
    ) {}

    public static function permitted(string $listingId, string $snapshotId, SummaryRequest $request): self
    {
        return new self($listingId, $snapshotId, $request, null);
    }

    public static function blocked(string $listingId, SummaryBlocker $blocker, ?string $snapshotId = null): self
    {
        return new self($listingId, $snapshotId, null, $blocker);
    }
}
