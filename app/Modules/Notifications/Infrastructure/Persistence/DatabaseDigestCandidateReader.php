<?php

namespace App\Modules\Notifications\Infrastructure\Persistence;

use App\Modules\Notifications\Application\Contracts\DigestCandidateReader;
use App\Modules\Notifications\Application\Data\DigestCandidate;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class DatabaseDigestCandidateReader implements DigestCandidateReader
{
    public function qualifyingSince(
        string $userId,
        ?string $rolePresetId,
        int $minScore,
        DateTimeImmutable $since,
        int $limit = 10,
        array $excludedEmployerIds = [],
    ): array {
        $baseQuery = DB::table('cluster_feed_items')
            ->where('user_id', $userId)
            ->where('cluster_status', 'active')
            ->where('score', '>=', $minScore)
            ->where(static function ($query) use ($since): void {
                $sinceFormatted = $since->format('Y-m-d H:i:sP');
                $query->where('first_seen_at', '>=', $sinceFormatted)
                    ->orWhere('material_change_at', '>=', $sinceFormatted)
                    ->orWhere('projected_at', '>=', $sinceFormatted);
            });

        if ($excludedEmployerIds !== []) {
            // A vacancy without an employer is never excluded, and NOT IN alone would drop it.
            $baseQuery->where(static function ($query) use ($excludedEmployerIds): void {
                $query->whereNull('employer_id')->orWhereNotIn('employer_id', $excludedEmployerIds);
            });
        }

        if ($rolePresetId !== null) {
            $baseQuery->where('preset_id', $rolePresetId);
        }

        $total = (clone $baseQuery)->count();
        if ($total === 0) {
            return ['total' => 0, 'items' => []];
        }

        $rows = $baseQuery
            ->orderByDesc('score')
            ->orderByDesc('published_at')
            ->orderBy('cluster_id')
            ->limit($limit)
            ->get([
                'cluster_id',
                'preset_name',
                'score',
                'title',
                'employer_name',
                'salary_max_minor',
                'salary_currency',
                'salary_period',
            ]);

        $items = [];
        foreach ($rows as $row) {
            $items[] = new DigestCandidate(
                clusterId: (string) $row->cluster_id,
                presetName: (string) $row->preset_name,
                score: (int) $row->score,
                title: (string) $row->title,
                employerName: is_string($row->employer_name) && trim($row->employer_name) !== ''
                    ? $row->employer_name
                    : 'Unknown employer',
                salaryMaxMinor: $row->salary_max_minor !== null ? (int) $row->salary_max_minor : null,
                salaryCurrency: is_string($row->salary_currency) ? $row->salary_currency : null,
                salaryPeriod: is_string($row->salary_period) ? $row->salary_period : null,
            );
        }

        return ['total' => $total, 'items' => $items];
    }
}
