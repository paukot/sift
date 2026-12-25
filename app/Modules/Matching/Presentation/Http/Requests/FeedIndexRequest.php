<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedSort;
use App\Modules\Matching\Application\FeedQuery;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The feed filters, all held in the URL so a filtered view can be bookmarked
 * and the back button restores it. A value that is not valid is a validation
 * error and not silently ignored, so a mistyped link never shows a different
 * feed than it names.
 */
final class FeedIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('use-sift') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'preset' => ['nullable', 'uuid'],
            'min_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'status' => ['nullable', 'array', 'max:20'],
            'status.*' => ['string', 'max:40'],
            'source' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,64}$/'],
            'work_mode' => ['nullable', 'array', 'max:3'],
            'work_mode.*' => ['string', Rule::in(['remote', 'hybrid', 'onsite'])],
            'seniority' => ['nullable', 'array', 'max:20'],
            'seniority.*' => ['string', 'regex:/^[a-z0-9][a-z0-9._+#-]{0,63}$/'],
            'salary' => ['nullable', Rule::in(['1', '0'])],
            'q' => ['nullable', 'string', 'max:100'],
            'closed' => ['nullable', Rule::in(['1'])],
            'expired' => ['nullable', Rule::in(['1'])],
            'show_blocked' => ['nullable', Rule::in(['1'])],
            'technology' => ['nullable', 'array', 'max:20'],
            'technology.*' => ['string', 'regex:/^[a-z0-9][a-z0-9._+#-]{0,63}$/'],
            'city' => ['nullable', 'array', 'max:20'],
            'city.*' => ['string', 'max:100'],
            'contract' => ['nullable', 'array', 'max:10'],
            'contract.*' => ['string', 'regex:/^[a-z0-9][a-z0-9._-]{0,63}$/'],
            'employer' => ['nullable', 'uuid'],
            'new' => ['nullable', Rule::in(['1'])],
            'changed' => ['nullable', Rule::in(['1'])],
            'sort' => ['nullable', Rule::enum(FeedSort::class)],
            'cursor' => ['nullable', 'string', 'max:500'],
            'open' => ['nullable', 'uuid'],
            PageSize::PARAMETER => PageSize::rules(),
        ];
    }

    public function criteria(): FeedCriteria
    {
        $text = trim($this->string('q')->toString());

        return new FeedCriteria(
            presetId: $this->filled('preset') ? $this->string('preset')->toString() : null,
            minScore: $this->filled('min_score') ? $this->integer('min_score') : null,
            workflowStatuses: $this->list('status'),
            sourceCode: $this->filled('source') ? $this->string('source')->toString() : null,
            workModes: $this->list('work_mode'),
            seniorityCodes: $this->list('seniority'),
            hasSalary: $this->filled('salary') ? $this->string('salary')->toString() === '1' : null,
            text: $text === '' ? null : $text,
            includeClosed: $this->string('closed')->toString() === '1',
            showBlocked: $this->string('show_blocked')->toString() === '1',
            technologies: $this->list('technology'),
            cities: $this->list('city'),
            contractTypes: $this->list('contract'),
            employerId: $this->filled('employer') ? $this->string('employer')->toString() : null,
            onlyNew: $this->string('new')->toString() === '1',
            onlyChanged: $this->string('changed')->toString() === '1',
            includeExpired: $this->string('expired')->toString() === '1',
            sort: $this->enum('sort', FeedSort::class) ?? FeedSort::Score,
        );
    }

    public function cursor(): ?string
    {
        return $this->filled('cursor') ? $this->string('cursor')->toString() : null;
    }

    /**
     * The vacancy open in the reading pane.
     */
    public function openVacancy(): ?string
    {
        return $this->filled('open') ? $this->string('open')->toString() : null;
    }

    /**
     * Whether the page only asks for the reading pane, so the list it already
     * has need not be built again.
     */
    public function wantsOnlyReading(): bool
    {
        return $this->header('X-Inertia-Partial-Component') === 'Feed/Index' && $this->header('X-Inertia-Partial-Data') === 'reading';
    }

    public function pageSize(): int
    {
        return PageSize::resolve($this->validated(PageSize::PARAMETER), FeedQuery::DEFAULT_LIMIT);
    }

    /**
     * @return list<string>
     */
    private function list(string $key): array
    {
        $values = $this->query($key);

        return is_array($values) ? array_values(array_unique(array_map(static fn (mixed $value): string => (string) $value, $values))) : [];
    }
}
