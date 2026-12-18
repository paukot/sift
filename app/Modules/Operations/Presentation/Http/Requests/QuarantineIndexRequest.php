<?php

namespace App\Modules\Operations\Presentation\Http\Requests;

use App\Modules\Operations\Application\BrowseQuarantineQuery;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Http\FormRequest;

final class QuarantineIndexRequest extends FormRequest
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
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            PageSize::PARAMETER => PageSize::rules(),
        ];
    }

    public function sourceCode(): ?string
    {
        $value = $this->validated('source');

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function pageNumber(): int
    {
        return $this->integer('page', 1);
    }

    public function pageSize(): int
    {
        return PageSize::resolve($this->validated(PageSize::PARAMETER), BrowseQuarantineQuery::PER_PAGE);
    }
}
