<?php

namespace App\Modules\Analytics\Presentation\Http\Requests;

use App\Modules\Analytics\Application\Data\ReportQuery;
use App\Modules\Analytics\Application\ResolveReportQuery;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The dashboard filters, all held in the address. A value that is not valid is
 * an error and not silently ignored, so a link never shows other numbers than
 * it names.
 */
class AnalyticsRequest extends FormRequest
{
    private ?ReportQuery $resolved = null;

    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'section' => ['nullable', Rule::in(ResolveReportQuery::sections())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'basis' => ['nullable', Rule::in(ResolveReportQuery::bases())],
            'source' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,64}$/'],
            'role' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9._+#-]{0,63}$/'],
            'seniority' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9._+#-]{0,63}$/'],
            'work_mode' => ['nullable', Rule::in(ResolveReportQuery::WORK_MODES)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $filters = $this->reportQuery($validator->validated())->filters;
                $days = (int) CarbonImmutable::parse($filters->from, 'UTC')->diffInDays(CarbonImmutable::parse($filters->to, 'UTC'), false) + 1;

                if ($days < 1) {
                    $validator->errors()->add('from', 'The first day must not be after the last.');
                } elseif ($days > ResolveReportQuery::MAXIMUM_DAYS) {
                    $validator->errors()->add('from', 'A range covers at most '.ResolveReportQuery::MAXIMUM_DAYS.' days.');
                }
            },
        ];
    }

    /**
     * @param  array<string, mixed>|null  $input
     */
    public function reportQuery(?array $input = null): ReportQuery
    {
        return $this->resolved ??= app(ResolveReportQuery::class)($input ?? $this->validated());
    }
}
