<?php

namespace App\Modules\Deduplication\Infrastructure\Persistence;

use App\Modules\Deduplication\Application\Contracts\BlockingKeyRepository;
use App\Modules\Deduplication\Application\Data\CandidateLookupResult;
use App\Modules\Deduplication\Application\Data\SkippedBlock;
use App\Modules\Deduplication\Domain\BlockingKeyKind;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentBlockingKeyRepository implements BlockingKeyRepository
{
    public function replaceForListing(
        string $listingId,
        string $snapshotId,
        string $sourceId,
        string $version,
        array $keys,
        DateTimeImmutable $at,
    ): void {
        $desired = [];

        foreach ($keys as $key) {
            $desired[$key->kind->value.'|'.$key->hash] = $key;
        }

        ksort($desired);

        $existing = DB::table('listing_blocking_keys')
            ->select(['snapshot_id', 'key_kind', 'key_hash'])
            ->where('source_listing_id', $listingId)
            ->where('version', $version)
            ->orderBy('key_kind')
            ->orderBy('key_hash')
            ->get();

        $existingSignatures = [];
        $allMatchSnapshot = true;

        foreach ($existing as $row) {
            if ((string) $row->snapshot_id !== $snapshotId) {
                $allMatchSnapshot = false;
            }

            $existingSignatures[] = $row->key_kind.'|'.$row->key_hash;
        }

        if ($allMatchSnapshot && $existingSignatures === array_keys($desired)) {
            return;
        }

        DB::transaction(function () use ($listingId, $snapshotId, $sourceId, $version, $desired, $at): void {
            DB::table('listing_blocking_keys')
                ->where('source_listing_id', $listingId)
                ->where('version', $version)
                ->delete();

            if ($desired === []) {
                return;
            }

            $timestamp = $at->format('Y-m-d H:i:sP');
            $rows = [];

            foreach ($desired as $key) {
                $rows[] = [
                    'id' => (string) Str::uuid7(),
                    'source_listing_id' => $listingId,
                    'snapshot_id' => $snapshotId,
                    'source_id' => $sourceId,
                    'version' => $version,
                    'key_kind' => $key->kind->value,
                    'key_hash' => $key->hash,
                    'created_at' => $timestamp,
                ];
            }

            DB::table('listing_blocking_keys')->insertOrIgnore($rows);
        });
    }

    public function findCandidates(
        string $listingId,
        string $sourceId,
        string $version,
        int $blockCap,
    ): CandidateLookupResult {
        $blockCounts = DB::select(
            <<<'SQL'
            WITH my_keys AS (
                SELECT key_kind, key_hash
                FROM listing_blocking_keys
                WHERE source_listing_id = ? AND version = ?
            )
            SELECT k.key_kind, k.key_hash, COUNT(*)::int AS block_size
            FROM my_keys m
            JOIN listing_blocking_keys k
              ON k.version = ?
             AND k.key_kind = m.key_kind
             AND k.key_hash = m.key_hash
            GROUP BY k.key_kind, k.key_hash
            SQL,
            [$listingId, $version, $version],
        );

        if ($blockCounts === []) {
            return new CandidateLookupResult([], []);
        }

        $eligiblePairs = [];
        $skipped = [];

        foreach ($blockCounts as $row) {
            $kind = BlockingKeyKind::from((string) $row->key_kind);
            $hash = (string) $row->key_hash;
            $size = (int) $row->block_size;

            if ($size > $blockCap) {
                $skipped[] = new SkippedBlock(
                    kind: $kind,
                    keyHash: $hash,
                    blockSize: $size,
                );

                continue;
            }

            if ($size > 1) {
                $eligiblePairs[] = [$kind->value, $hash];
            }
        }

        if ($eligiblePairs === []) {
            return new CandidateLookupResult([], $skipped);
        }

        $placeholders = implode(', ', array_fill(0, count($eligiblePairs), '(?, ?)'));
        $bindings = [$version, $sourceId, $listingId];

        foreach ($eligiblePairs as [$kindValue, $hashValue]) {
            $bindings[] = $kindValue;
            $bindings[] = $hashValue;
        }

        $rows = DB::select(
            <<<SQL
            SELECT DISTINCT source_listing_id
            FROM listing_blocking_keys
            WHERE version = ?
              AND source_id <> ?
              AND source_listing_id <> ?
              AND (key_kind, key_hash) IN ({$placeholders})
            ORDER BY source_listing_id
            SQL,
            $bindings,
        );

        $candidateIds = [];

        foreach ($rows as $row) {
            $candidateIds[] = (string) $row->source_listing_id;
        }

        return new CandidateLookupResult($candidateIds, $skipped);
    }

    public function countForVersion(string $version): int
    {
        return DB::table('listing_blocking_keys')
            ->where('version', $version)
            ->count();
    }
}
