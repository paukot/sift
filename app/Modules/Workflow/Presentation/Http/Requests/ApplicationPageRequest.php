<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\Data\ApplicationQuery;
use App\Modules\Workflow\Application\Data\ApplicationRow;
use Illuminate\Validation\Rule;

/**
 * The applications page's filters and order, and the company and title it is
 * asked to look for in the feed while an application is being entered.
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
            'sort' => ['nullable', Rule::in(['applied', 'stage', 'follow_up'])],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'company' => ['nullable', 'string', 'max:200'],
            'title' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function applicationQuery(): ApplicationQuery
    {
        $sort = $this->optionalString('sort');

        return new ApplicationQuery(
            stage: $this->optionalString('stage'),
            kind: $this->optionalString('kind'),
            sort: $sort === 'stage' || $sort === 'follow_up' ? $sort : 'applied',
            direction: $this->optionalString('dir') === 'asc' ? 'asc' : 'desc',
        );
    }

    public function company(): string
    {
        return $this->string('company')->toString();
    }

    public function title(): string
    {
        return $this->string('title')->toString();
    }
}
