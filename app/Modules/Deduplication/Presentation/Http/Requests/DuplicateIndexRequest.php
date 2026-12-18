<?php

namespace App\Modules\Deduplication\Presentation\Http\Requests;

use App\Modules\Deduplication\Application\BrowseDuplicateCandidates;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Http\FormRequest;

final class DuplicateIndexRequest extends FormRequest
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
        return PageSize::resolve($this->validated(PageSize::PARAMETER), BrowseDuplicateCandidates::DEFAULT_LIMIT);
    }
}
