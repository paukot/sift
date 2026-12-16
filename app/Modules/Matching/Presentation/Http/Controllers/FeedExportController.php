<?php

namespace App\Modules\Matching\Presentation\Http\Controllers;

use App\Modules\Matching\Application\ExportFeed;
use App\Modules\Matching\Presentation\Http\Requests\FeedIndexRequest;
use App\Shared\Presentation\Csv;
use Illuminate\Http\Response;

/**
 * Downloads the feed with the filters of the address, as CSV or JSON.
 */
final class FeedExportController
{
    public function __invoke(FeedIndexRequest $request, ExportFeed $export): Response
    {
        $rows = $export((string) $request->user()?->getKey(), $request->criteria());
        $json = $request->query('format') === 'json';
        $headers = [
            'Content-Disposition' => 'attachment; filename="sift-feed.'.($json ? 'json' : 'csv').'"',
            'X-Content-Type-Options' => 'nosniff',
        ];

        return $json
            ? response(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 200, ['Content-Type' => 'application/json; charset=UTF-8', ...$headers])
            : response(Csv::encode(ExportFeed::COLUMNS, $rows), 200, ['Content-Type' => 'text/csv; charset=UTF-8', ...$headers]);
    }
}
