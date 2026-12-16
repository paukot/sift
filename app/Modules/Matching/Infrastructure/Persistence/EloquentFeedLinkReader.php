<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedLinkReader;
use Illuminate\Support\Facades\DB;

final class EloquentFeedLinkReader implements FeedLinkReader
{
    public function links(array $listingIds): array
    {
        $links = [];
        $rows = DB::table('source_listings')
            ->join('sources', 'sources.id', '=', 'source_listings.source_id')
            ->whereIn('source_listings.id', $listingIds)
            ->get(['source_listings.id', 'sources.code', 'source_listings.canonical_url', 'source_listings.lifecycle_status']);

        foreach ($rows as $row) {
            $links[(string) $row->id] = [
                'source' => (string) $row->code,
                'url' => (string) $row->canonical_url,
                'isLive' => (string) $row->lifecycle_status !== 'removed',
            ];
        }

        return $links;
    }
}
