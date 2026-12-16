<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\Data\ApplicationRow;
use Illuminate\Validation\Rule;

final class ApplicationStageRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(ApplicationRow::STAGES)]];
    }

    public function status(): string
    {
        return $this->string('status')->toString();
    }
}
