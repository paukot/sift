<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

final class TagRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80']];
    }

    public function tagName(): string
    {
        return $this->string('name')->toString();
    }
}
