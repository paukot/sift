<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

final class NoteRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }

    public function body(): string
    {
        return $this->string('body')->toString();
    }
}
