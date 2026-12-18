<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use App\Modules\Operations\Application\BrowseListingsQuery;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListingsIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'source' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', Rule::in(BrowseListingsQuery::LIFECYCLE_STATUSES)],
            'q' => ['nullable', 'string', 'max:200'],
            'work_mode' => ['nullable', 'string', Rule::in(BrowseListingsQuery::WORK_MODES)],
            'seniority' => ['nullable', 'string', 'max:64'],
            'has_salary' => ['nullable', 'string', Rule::in(['1', '0', 'yes', 'no', 'true', 'false'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            PageSize::PARAMETER => PageSize::rules(),
            'sort' => ['nullable', 'string', Rule::in(BrowseListingsQuery::SORT_KEYS)],
            'dir' => ['nullable', 'string', Rule::in(BrowseListingsQuery::SORT_DIRECTIONS)],
            'show_blocked' => ['nullable', 'string', Rule::in(['1', '0'])],
            'min_score' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function sourceCode(): ?string
    {
        return $this->cleanString('source');
    }

    public function lifecycleStatus(): ?string
    {
        return $this->cleanString('status');
    }

    public function search(): ?string
    {
        return $this->cleanString('q');
    }

    public function workMode(): ?string
    {
        return $this->cleanString('work_mode');
    }

    public function seniority(): ?string
    {
        return $this->cleanString('seniority');
    }

    public function hasSalary(): ?bool
    {
        $raw = $this->cleanString('has_salary');

        return match ($raw) {
            '1', 'yes', 'true' => true,
            '0', 'no', 'false' => false,
            default => null,
        };
    }

    public function hasSalaryParam(): string
    {
        return match ($this->hasSalary()) {
            true => '1',
            false => '0',
            null => '',
        };
    }

    public function sortKey(): ?string
    {
        return $this->cleanString('sort');
    }

    public function sortDirection(): ?string
    {
        return $this->cleanString('dir');
    }

    public function showsBlocked(): bool
    {
        return $this->cleanString('show_blocked') === '1';
    }

    public function minScore(): ?int
    {
        $score = $this->cleanString('min_score');

        return $score === null ? null : (int) $score;
    }

    public function pageNumber(): int
    {
        return $this->integer('page', 1);
    }

    public function pageSize(): int
    {
        return PageSize::resolve($this->validated(PageSize::PARAMETER), BrowseListingsQuery::PER_PAGE);
    }

    private function cleanString(string $key): ?string
    {
        $value = $this->validated($key);

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
