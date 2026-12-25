<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

final class SentCvRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['cv_id' => ['nullable', 'uuid']];
    }
}
