<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

final class SavedAnswerRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['label' => 'name', 'body' => 'answer'];
    }

    public function label(): string
    {
        return $this->string('label')->toString();
    }

    public function body(): string
    {
        return $this->string('body')->toString();
    }
}
