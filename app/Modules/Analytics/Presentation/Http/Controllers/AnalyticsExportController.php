<?php

namespace App\Modules\Analytics\Presentation\Http\Controllers;

use App\Modules\Analytics\Application\BuildReport;
use App\Modules\Analytics\Presentation\Http\ReportPresenter;
use App\Modules\Analytics\Presentation\Http\Requests\AnalyticsExportRequest;
use App\Shared\Presentation\Csv;
use Illuminate\Http\Response;

/**
 * Downloads the table of one chart, as the page shows it for the same filters.
 * Charts hold counts and figures, never listing content.
 */
final class AnalyticsExportController
{
    public function __construct(private readonly ReportPresenter $presenter) {}

    public function __invoke(AnalyticsExportRequest $request, BuildReport $report): Response
    {
        $query = $request->reportQuery();
        $result = $report((string) $request->user()?->getKey(), $query->section, $query->filters);
        $chart = null;

        foreach ($result->charts as $candidate) {
            if ($candidate->id === $request->string('chart')->toString()) {
                $chart = $candidate;
            }
        }

        abort_if($chart === null, 404);

        $format = $request->string('format', 'csv')->toString();
        $name = "sift-{$chart->id}-{$result->filters->basis->value}-{$result->filters->from}-{$result->filters->to}.{$format}";
        $headers = ['Content-Disposition' => "attachment; filename=\"{$name}\"", 'X-Content-Type-Options' => 'nosniff'];

        if ($format === 'json') {
            $body = json_encode([
                'filters' => $this->presenter->filters($result),
                'context' => $this->presenter->context($result),
                'chart' => $this->presenter->chart($chart),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            return response($body, 200, ['Content-Type' => 'application/json; charset=UTF-8', ...$headers]);
        }

        return response(Csv::encode($chart->columns, $chart->rows), 200, ['Content-Type' => 'text/csv; charset=UTF-8', ...$headers]);
    }
}
