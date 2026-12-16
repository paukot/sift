<?php

namespace App\Modules\Deduplication\Infrastructure\Persistence;

use App\Modules\Deduplication\Application\Contracts\DedupOverrideRepository;
use App\Modules\Deduplication\Application\Data\DedupOverride;
use App\Modules\Deduplication\Application\Data\NewDedupOverride;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Infrastructure\Models\DedupOverrideRecord;
use Illuminate\Support\Facades\DB;

final class EloquentDedupOverrideRepository implements DedupOverrideRepository
{
    public function activeForPair(ListingPair $pair, ?string $userId = null): ?DedupOverride
    {
        $query = DedupOverrideRecord::query()
            ->where('left_listing_id', $pair->leftListingId)
            ->where('right_listing_id', $pair->rightListingId)
            ->whereNull('superseded_at');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $record = $query->orderByDesc('created_at')->first();

        return $record === null ? null : $this->toDto($record);
    }

    public function activeForListing(string $listingId, ?string $userId = null): array
    {
        $query = DedupOverrideRecord::query()
            ->whereNull('superseded_at')
            ->where(static function ($pair) use ($listingId): void {
                $pair->where('left_listing_id', $listingId)
                    ->orWhere('right_listing_id', $listingId);
            });

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $records = $query->orderByDesc('created_at')->get();
        $results = [];

        foreach ($records as $record) {
            $results[] = $this->toDto($record);
        }

        return $results;
    }

    public function record(NewDedupOverride $override): DedupOverride
    {
        return DB::transaction(function () use ($override): DedupOverride {
            $timestamp = $override->createdAt->format('Y-m-d H:i:sP');

            DedupOverrideRecord::query()
                ->where('user_id', $override->userId)
                ->where('left_listing_id', $override->pair->leftListingId)
                ->where('right_listing_id', $override->pair->rightListingId)
                ->whereNull('superseded_at')
                ->update(['superseded_at' => $timestamp]);

            $record = new DedupOverrideRecord([
                'user_id' => $override->userId,
                'left_listing_id' => $override->pair->leftListingId,
                'right_listing_id' => $override->pair->rightListingId,
                'kind' => $override->kind,
                'reason' => $override->reason,
                'prior_evidence' => $override->priorEvidence,
                'superseded_at' => null,
                'created_at' => $timestamp,
            ]);
            $record->id = $override->id;
            $record->save();

            return $this->toDto($record);
        });
    }

    public function activeCount(): int
    {
        return DedupOverrideRecord::query()->whereNull('superseded_at')->count();
    }

    private function toDto(DedupOverrideRecord $record): DedupOverride
    {
        return new DedupOverride(
            id: $record->id,
            userId: $record->user_id,
            pair: ListingPair::of($record->left_listing_id, $record->right_listing_id),
            kind: $record->kind,
            reason: $record->reason,
            priorEvidence: $record->prior_evidence,
            supersededAt: $record->superseded_at?->toDateTimeImmutable(),
            createdAt: $record->created_at->toDateTimeImmutable(),
        );
    }
}
