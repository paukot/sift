<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\BulkTransitionJobs;
use Illuminate\Validation\Rule;

final class BulkJobRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(array_keys(BulkTransitionJobs::ACTIONS))],
            'clusters' => ['required', 'array', 'min:1', 'max:'.BulkTransitionJobs::MAX_VACANCIES],
            'clusters.*' => ['required', 'uuid'],
        ];
    }

    public function action(): string
    {
        return $this->string('action')->toString();
    }

    /**
     * @return list<string>
     */
    public function clusterIds(): array
    {
        $ids = $this->input('clusters');

        return is_array($ids) ? array_values(array_map(static fn (mixed $id): string => (string) $id, $ids)) : [];
    }
}
