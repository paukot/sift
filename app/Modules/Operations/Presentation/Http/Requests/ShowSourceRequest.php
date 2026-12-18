<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use App\Modules\Operations\Application\SourceDetailQuery;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Paging of the run history on a source page: an opaque cursor and one of the shared page sizes.
 */
final class ShowSourceRequest extends FormRequest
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
            'cursor' => ['nullable', 'string', 'max:512'],
            PageSize::PARAMETER => PageSize::rules(),
        ];
    }

    public function cursor(): ?string
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) && $cursor !== '' ? $cursor : null;
    }

    public function pageSize(): int
    {
        return PageSize::resolve($this->validated(PageSize::PARAMETER), SourceDetailQuery::DEFAULT_RUNS_PER_PAGE);
    }
}
