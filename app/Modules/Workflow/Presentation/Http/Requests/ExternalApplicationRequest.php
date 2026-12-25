<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\ExternalApplicationInput;
use Illuminate\Validation\Rule;

final class ExternalApplicationRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:200'],
            'title' => ['required', 'string', 'max:200'],
            'url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'applied_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => ['required', Rule::in(ApplicationRow::STAGES)],
            'channel' => ['nullable', 'string', 'max:60'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
            'next_action' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'cv_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['url' => 'link', 'applied_on' => 'application date', 'status' => 'stage', 'follow_up_on' => 'follow-up date', 'cv_id' => 'CV'];
    }

    public function application(): ExternalApplicationInput
    {
        return new ExternalApplicationInput(
            company: $this->string('company')->toString(),
            title: $this->string('title')->toString(),
            url: $this->optionalString('url'),
            appliedOn: $this->string('applied_on')->toString(),
            status: $this->string('status')->toString(),
            channel: $this->optionalString('channel'),
            followUpOn: $this->optionalString('follow_up_on'),
            nextAction: $this->optionalString('next_action'),
            notes: $this->optionalString('notes'),
            cvId: $this->cvId(),
        );
    }
}
