<?php

namespace App\Modules\Deduplication\Infrastructure\Persistence;

use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\DedupCandidate;
use App\Modules\Deduplication\Application\Data\NewDedupCandidate;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentDedupCandidateRepository implements DedupCandidateRepository
{
    public function find(string $candidateId): ?DedupCandidate
    {
        $record = DedupCandidateRecord::query()->find($candidateId);

        return $record === null ? null : $this->toDto($record);
    }

    public function insertIfAbsent(NewDedupCandidate $candidate, DateTimeImmutable $at): bool
    {
        $timestamp = $at->format('Y-m-d H:i:sP');

        $inserted = DB::table('dedup_candidates')->insertOrIgnore([
            'id' => $candidate->id,
            'left_listing_id' => $candidate->pair->leftListingId,
            'right_listing_id' => $candidate->pair->rightListingId,
            'rule_version' => $candidate->ruleVersion,
            'input_hash' => $candidate->inputHash,
            'score' => $candidate->score,
            'proposed_decision' => $candidate->proposedDecision->value,
            'evidence' => json_encode($candidate->evidence, JSON_THROW_ON_ERROR),
            'user_decision' => null,
            'decided_by_user_id' => null,
            'decided_at' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $inserted > 0;
    }

    public function markDecided(string $candidateId, CandidateUserDecision $decision, string $userId, DateTimeImmutable $at): void
    {
        $timestamp = $at->format('Y-m-d H:i:sP');

        DedupCandidateRecord::query()
            ->whereKey($candidateId)
            ->update([
                'user_decision' => $decision->value,
                'decided_by_user_id' => $userId,
                'decided_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
    }

    public function markOpenCandidatesForPair(ListingPair $pair, CandidateUserDecision $decision, string $userId, DateTimeImmutable $at): int
    {
        $timestamp = $at->format('Y-m-d H:i:sP');

        return DedupCandidateRecord::query()
            ->where('left_listing_id', $pair->leftListingId)
            ->where('right_listing_id', $pair->rightListingId)
            ->whereNull('user_decision')
            ->update([
                'user_decision' => $decision->value,
                'decided_by_user_id' => $userId,
                'decided_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
    }

    public function openReviewCandidatesForListing(string $listingId): array
    {
        $records = DedupCandidateRecord::query()
            ->where('proposed_decision', CandidateDecision::Review->value)
            ->whereNull('user_decision')
            ->where(static function ($query) use ($listingId): void {
                $query->where('left_listing_id', $listingId)
                    ->orWhere('right_listing_id', $listingId);
            })
            ->orderByDesc('score')
            ->orderBy('id')
            ->get();

        $results = [];

        foreach ($records as $record) {
            $results[] = $this->toDto($record);
        }

        return $results;
    }

    public function counts(): array
    {
        $row = DB::table('dedup_candidates')
            ->selectRaw("COUNT(*) FILTER (WHERE proposed_decision = 'review' AND user_decision IS NULL) AS open_review")
            ->selectRaw("COUNT(*) FILTER (WHERE proposed_decision = 'automatic') AS automatic")
            ->selectRaw("COUNT(*) FILTER (WHERE user_decision = 'same') AS decided_same")
            ->selectRaw("COUNT(*) FILTER (WHERE user_decision = 'different') AS decided_different")
            ->selectRaw("COUNT(*) FILTER (WHERE user_decision = 'skipped') AS skipped")
            ->first();

        return [
            'open_review' => $row === null ? 0 : (int) $row->open_review,
            'automatic' => $row === null ? 0 : (int) $row->automatic,
            'decided_same' => $row === null ? 0 : (int) $row->decided_same,
            'decided_different' => $row === null ? 0 : (int) $row->decided_different,
            'skipped' => $row === null ? 0 : (int) $row->skipped,
        ];
    }

    private function toDto(DedupCandidateRecord $record): DedupCandidate
    {
        return new DedupCandidate(
            id: $record->id,
            pair: ListingPair::of($record->left_listing_id, $record->right_listing_id),
            ruleVersion: $record->rule_version,
            inputHash: $record->input_hash,
            score: $record->score,
            proposedDecision: $record->proposed_decision,
            evidence: $record->evidence,
            userDecision: $record->user_decision,
            decidedByUserId: $record->decided_by_user_id,
            decidedAt: $record->decided_at?->toDateTimeImmutable(),
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
        );
    }
}
