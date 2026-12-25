<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\BulkTransitionJobs;

final class UndoMovesRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'clusters' => ['required', 'array', 'min:1', 'max:'.BulkTransitionJobs::MAX_VACANCIES],
            'clusters.*' => ['required', 'uuid'],
        ];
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
