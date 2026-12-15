<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedWorkflowStatusWriter;
use Illuminate\Support\Facades\DB;

final class EloquentFeedWorkflowStatusWriter implements FeedWorkflowStatusWriter
{
    public function setStatus(string $userId, string $clusterId, string $status): void
    {
        DB::table('cluster_feed_items')
            ->where('user_id', $userId)
            ->where('cluster_id', $clusterId)
            ->update(['workflow_status' => $status]);
    }
}
