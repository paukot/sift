<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

final class FollowUpRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            'next_action' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function followUpOn(): ?string
    {
        return $this->optionalString('follow_up_on');
    }

    public function nextAction(): ?string
    {
        return $this->optionalString('next_action');
    }
}
