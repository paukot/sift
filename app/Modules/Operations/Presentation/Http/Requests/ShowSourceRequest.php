<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use App\Modules\Operations\Application\SourceDetailQuery;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Paging of the run history on a source page: an opaque cursor and a page size.
 */
final class ShowSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:512'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.SourceDetailQuery::MAX_RUNS_PER_PAGE],
        ];
    }

    public function cursor(): ?string
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) && $cursor !== '' ? $cursor : null;
    }

    public function limit(): int
    {
        return $this->integer('limit', SourceDetailQuery::DEFAULT_RUNS_PER_PAGE);
    }
}
