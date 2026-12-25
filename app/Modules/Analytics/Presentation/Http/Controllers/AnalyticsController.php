<?php

namespace App\Modules\Analytics\Presentation\Http\Controllers;

use App\Modules\Analytics\Application\BuildReport;
use App\Modules\Analytics\Application\ListMissingSkills;
use App\Modules\Analytics\Application\ResolveReportQuery;
use App\Modules\Analytics\Presentation\Http\ReportPresenter;
use App\Modules\Analytics\Presentation\Http\Requests\AnalyticsRequest;
use Inertia\Inertia;
use Inertia\Response;

final class AnalyticsController
{
    public function __construct(private readonly ReportPresenter $presenter) {}

    public function index(AnalyticsRequest $request, BuildReport $report, ResolveReportQuery $resolve, ListMissingSkills $missingSkills): Response
    {
        $query = $request->reportQuery();
        $userId = (string) $request->user()?->getKey();
        $missing = $missingSkills($userId, $query->section);
        $result = $report($userId, $query->section, $query->filters);

        return Inertia::render('Analytics/Index', [
            'section' => $query->section->value,
            'filters' => $this->presenter->filters($result),
            'options' => $resolve->options(),
            'context' => $this->presenter->context($result),
            'charts' => array_map($this->presenter->chart(...), $result->charts),
            'missingSkills' => $missing === null ? null : array_map($this->presenter->missingSkills(...), $missing),
            'urls' => [
                'index' => route('analytics.index', absolute: false),
                'export' => route('analytics.export', absolute: false),
            ],
        ]);
    }
}
