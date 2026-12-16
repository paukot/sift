<?php

namespace App\Modules\Deduplication\Infrastructure\Persistence;

use App\Modules\Deduplication\Application\Contracts\DedupCandidateRepository;
use App\Modules\Deduplication\Application\Data\CandidateCursorPage;
use App\Modules\Deduplication\Application\Data\CandidateQueueRecord;
use App\Modules\Deduplication\Application\Data\DedupCandidate;
use App\Modules\Deduplication\Application\Data\NewDedupCandidate;
use App\Modules\Deduplication\Application\DeduplicationRejected;
use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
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

    public function openReviewPage(?string $cursor = null, int $limit = 25): CandidateCursorPage
    {
        $limit = max(1, min($limit, 100));
        $position = $this->decodeCursor($cursor);

        $base = $this->openReviewQuery();

        $openCount = (clone $base)->count();

        if ($position !== null) {
            [$cursorScore, $cursorId] = $position;
            $base->where(static function ($query) use ($cursorScore, $cursorId): void {
                $query->where('score', '<', $cursorScore)
                    ->orWhere(static function ($tie) use ($cursorScore, $cursorId): void {
                        $tie->where('score', $cursorScore)
                            ->where('id', '>', $cursorId);
                    });
            });
        }

        $records = $base
            ->orderByDesc('score')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $records->count() > $limit;
        $items = [];

        foreach ($records->take($limit) as $record) {
            $evidence = $record->evidence;
            $items[] = new CandidateQueueRecord(
                id: $record->id,
                leftListingId: $record->left_listing_id,
                rightListingId: $record->right_listing_id,
                score: $record->score,
                proposedDecision: $record->proposed_decision,
                ruleVersion: $record->rule_version,
                agencyCapped: (bool) ($evidence['agencyCapped'] ?? false),
                employerCompatibility: is_string($evidence['employerCompatibility'] ?? null) ? $evidence['employerCompatibility'] : 'unknown',
                createdAt: $record->created_at->toDateTimeImmutable(),
            );
        }

        $nextCursor = null;

        if ($hasMore && $items !== []) {
            $last = $items[array_key_last($items)];
            $nextCursor = $this->encodeCursor($last->score, $last->id);
        }

        return new CandidateCursorPage($items, $nextCursor, $openCount);
    }

    /**
     * The review queue: one row per pair still waiting for a decision. A pair is
     * left out once it was marked different, once a newer scoring replaced the
     * row (a new snapshot or rule version), or once both listings share a vacancy.
     *
     * @return Builder<DedupCandidateRecord>
     */
    private function openReviewQuery(): Builder
    {
        return DedupCandidateRecord::query()
            ->where('proposed_decision', CandidateDecision::Review->value)
            ->whereNull('user_decision')
            ->whereNotExists(static function (QueryBuilder $override): void {
                $override->selectRaw('1')
                    ->from('dedup_overrides')
                    ->whereColumn('dedup_overrides.left_listing_id', 'dedup_candidates.left_listing_id')
                    ->whereColumn('dedup_overrides.right_listing_id', 'dedup_candidates.right_listing_id')
                    ->where('dedup_overrides.kind', 'different')
                    ->whereNull('dedup_overrides.superseded_at');
            })
            ->whereNotExists(static function (QueryBuilder $newer): void {
                $newer->selectRaw('1')
                    ->from('dedup_candidates as newer')
                    ->whereColumn('newer.left_listing_id', 'dedup_candidates.left_listing_id')
                    ->whereColumn('newer.right_listing_id', 'dedup_candidates.right_listing_id')
                    ->whereColumn('newer.id', '>', 'dedup_candidates.id');
            })
            ->whereNotExists(static function (QueryBuilder $shared): void {
                $shared->selectRaw('1')
                    ->from('job_cluster_members as left_member')
                    ->join('job_cluster_members as right_member', 'right_member.cluster_id', '=', 'left_member.cluster_id')
                    ->whereColumn('left_member.source_listing_id', 'dedup_candidates.left_listing_id')
                    ->whereColumn('right_member.source_listing_id', 'dedup_candidates.right_listing_id')
                    ->whereNull('left_member.removed_at')
                    ->whereNull('right_member.removed_at');
            });
    }

    /**
     * @return array{0: int, 1: string}|null
     */
    private function decodeCursor(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $padded = str_replace(['-', '_'], ['+', '/'], $cursor);
        $decoded = base64_decode($padded, true);

        if ($decoded === false) {
            throw new DeduplicationRejected('The candidate page cursor is invalid.');
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload) || ! is_int($payload['score'] ?? null) || ! is_string($payload['id'] ?? null) || $payload['id'] === '') {
            throw new DeduplicationRejected('The candidate page cursor is invalid.');
        }

        return [$payload['score'], $payload['id']];
    }

    private function encodeCursor(int $score, string $id): string
    {
        $json = json_encode(['score' => $score, 'id' => $id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    public function counts(): array
    {
        $row = DB::table('dedup_candidates')
            ->selectRaw("COUNT(*) FILTER (WHERE proposed_decision = 'automatic') AS automatic")
            ->selectRaw("COUNT(*) FILTER (WHERE user_decision = 'same') AS decided_same")
            ->selectRaw("COUNT(*) FILTER (WHERE user_decision = 'different') AS decided_different")
            ->selectRaw("COUNT(*) FILTER (WHERE user_decision = 'skipped') AS skipped")
            ->first();

        return [
            'open_review' => $this->openReviewQuery()->count(),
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
