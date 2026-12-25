<?php

namespace App\Modules\Analytics\Presentation\Http;

use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\Report;

/**
 * A report as page props and as the context of an export.
 */
final class ReportPresenter
{
    /**
     * The filters as their address values.
     *
     * @return array<string, string>
     */
    public function filters(Report $report): array
    {
        $filters = $report->filters;

        return [
            'from' => $filters->from,
            'to' => $filters->to,
            'basis' => $filters->basis->value,
            'source' => $filters->sourceCode ?? '',
            'role' => $filters->roleCode ?? '',
            'seniority' => $filters->seniorityCode ?? '',
            'work_mode' => $filters->workMode ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function context(Report $report): array
    {
        return [
            'asOf' => $report->asOf,
            'timezone' => $report->timezone,
            'refreshedAt' => $report->refreshedAt?->format(DATE_ATOM),
            'version' => $report->version,
            'builtDays' => $report->builtDays,
            'basisLabel' => $report->filters->basis->label(),
            'sources' => $report->sources,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function chart(Chart $chart): array
    {
        return [
            'id' => $chart->id,
            'title' => $chart->title,
            'kind' => $chart->kind,
            'category' => $chart->category,
            'series' => $chart->series,
            'columns' => $chart->columns,
            'rows' => $chart->rows,
            'sample' => $chart->sample,
            'sampleOf' => $chart->sampleOf,
            'notes' => $chart->notes,
        ];
    }

    /**
     * @param  array{presetId: string, presetName: string, jobs: int, skills: list<array{code: string, name: string, jobs: int}>}  $preset
     * @return array{presetName: string, jobs: int, skills: list<array{name: string, jobs: int, addUrl: string}>}
     */
    public function missingSkills(array $preset): array
    {
        return [
            'presetName' => $preset['presetName'],
            'jobs' => $preset['jobs'],
            'skills' => array_map(static fn (array $skill): array => [
                'name' => $skill['name'],
                'jobs' => $skill['jobs'],
                'addUrl' => route('presets.versions.create', [$preset['presetId'], 'skill' => $skill['code']], absolute: false),
            ], $preset['skills']),
        ];
    }
}
