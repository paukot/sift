<?php

namespace App\Modules\Analytics\Presentation\Http\Controllers;

use App\Modules\Analytics\Application\BuildReport;
use App\Modules\Analytics\Application\ResolveReportQuery;
use App\Modules\Analytics\Presentation\Http\ReportPresenter;
use App\Modules\Analytics\Presentation\Http\Requests\AnalyticsRequest;
use Inertia\Inertia;
use Inertia\Response;

final class AnalyticsController
{
    public function __construct(private readonly ReportPresenter $presenter) {}

    public function index(AnalyticsRequest $request, BuildReport $report, ResolveReportQuery $resolve): Response
    {
        $query = $request->reportQuery();
        $result = $report((string) $request->user()?->getKey(), $query->section, $query->filters);

        return Inertia::render('Analytics/Index', [
            'section' => $query->section->value,
            'filters' => $this->presenter->filters($result),
            'options' => $resolve->options(),
            'context' => $this->presenter->context($result),
            'charts' => array_map($this->presenter->chart(...), $result->charts),
            'urls' => [
                'index' => route('analytics.index', absolute: false),
                'export' => route('analytics.export', absolute: false),
            ],
        ]);
    }
}
