<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\Data\ApplicationQuery;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Shared\Presentation\PageSize;
use Illuminate\Validation\Rule;

/**
 * The applications page's filters and order, and what it is asked to look for
 * while an application is being entered: the company and title to find in the
 * feed, and the text to find among the fetched vacancies.
 */
final class ApplicationPageRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'stage' => ['nullable', Rule::in(ApplicationRow::STAGES)],
            'kind' => ['nullable', Rule::in([ApplicationRow::SIFT, ApplicationRow::MANUAL])],
            'sort' => ['nullable', Rule::in(['applied', 'stage', 'follow_up', 'quiet'])],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'company' => ['nullable', 'string', 'max:200'],
            'title' => ['nullable', 'string', 'max:200'],
            'find' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            PageSize::PARAMETER => PageSize::rules(),
        ];
    }

    public function applicationQuery(): ApplicationQuery
    {
        $sort = $this->optionalString('sort');

        return new ApplicationQuery(
            stage: $this->optionalString('stage'),
            kind: $this->optionalString('kind'),
            sort: in_array($sort, ['stage', 'follow_up', 'quiet'], true) ? $sort : 'applied',
            direction: $this->optionalString('dir') === 'asc' ? 'asc' : 'desc',
            page: $this->integer('page', 1),
            perPage: PageSize::resolve($this->validated(PageSize::PARAMETER), ApplicationQuery::PER_PAGE),
        );
    }

    public function company(): string
    {
        return $this->string('company')->toString();
    }

    public function find(): string
    {
        return $this->string('find')->toString();
    }

    public function title(): string
    {
        return $this->string('title')->toString();
    }
}
