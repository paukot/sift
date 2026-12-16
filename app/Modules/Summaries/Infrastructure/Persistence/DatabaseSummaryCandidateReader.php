<?php

namespace App\Modules\Summaries\Infrastructure\Persistence;

use App\Modules\Summaries\Application\Contracts\SummaryCandidateReader;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DatabaseSummaryCandidateReader implements SummaryCandidateReader
{
    public function listingIds(
        array $policyVersionsBySourceId,
        string $model,
        string $promptVersion,
        int $schemaVersion,
        array $excludedWorkflowStatuses,
        int $limit,
    ): array {
        if ($policyVersionsBySourceId === []) {
            return [];
        }

        $rows = DB::table('cluster_feed_items as feed')
            ->join('ai_settings as setting', static function ($join): void {
                $join->on('setting.user_id', '=', 'feed.user_id')->where('setting.enabled', true);
            })
            ->join('users', static function ($join): void {
                $join->on('users.id', '=', 'feed.user_id')->whereNull('users.deleted_at');
            })
            ->join('job_cluster_members as member', static function ($join): void {
                $join->on('member.cluster_id', '=', 'feed.cluster_id')->whereNull('member.removed_at');
            })
            ->join('source_listings as listing', 'listing.id', '=', 'member.source_listing_id')
            ->join('listing_snapshots as snapshot', 'snapshot.id', '=', 'listing.current_snapshot_id')
            ->where('feed.cluster_status', 'active')
            ->whereNotIn('feed.workflow_status', $excludedWorkflowStatuses)
            ->where('listing.lifecycle_status', '!=', 'removed')
            ->whereNotNull('snapshot.description')
            ->where(static function (Builder $query) use ($policyVersionsBySourceId, $model, $promptVersion, $schemaVersion): void {
                foreach ($policyVersionsBySourceId as $sourceId => $policyVersion) {
                    $query->orWhere(static fn (Builder $source) => $source
                        ->where('listing.source_id', $sourceId)
                        ->whereNotExists(static fn (Builder $job) => $job
                            ->from('ai_summary_jobs')
                            ->whereColumn('ai_summary_jobs.snapshot_id', 'snapshot.id')
                            ->where('model', $model)
                            ->where('prompt_version', $promptVersion)
                            ->where('schema_version', $schemaVersion)
                            ->where('policy_version', $policyVersion)));
                }
            })
            ->groupBy('listing.id')
            ->orderByRaw('max(feed.score) DESC')
            ->orderBy('listing.id')
            ->limit($limit)
            ->pluck('listing.id');

        return array_values($rows->map(static fn (mixed $id): string => (string) $id)->all());
    }
}
