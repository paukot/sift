<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use App\Modules\Workflow\Application\Data\ApplicationRow;
use App\Modules\Workflow\Application\Data\TrackedVacancyInput;
use Illuminate\Validation\Rule;

/**
 * An application to a vacancy Sift fetched, picked on the applications page.
 */
final class TrackedVacancyRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'cluster_id' => ['required', 'uuid'],
            'applied_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'applied_listing_id' => ['nullable', 'uuid'],
            'status' => ['required', Rule::in(ApplicationRow::STAGES)],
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
        return ['cluster_id' => 'vacancy', 'applied_on' => 'application date', 'applied_listing_id' => 'board', 'status' => 'stage', 'follow_up_on' => 'follow-up date', 'cv_id' => 'CV'];
    }

    public function vacancy(): TrackedVacancyInput
    {
        return new TrackedVacancyInput(
            clusterId: $this->string('cluster_id')->toString(),
            appliedOn: $this->string('applied_on')->toString(),
            appliedListingId: $this->optionalString('applied_listing_id'),
            status: $this->string('status')->toString(),
            followUpOn: $this->optionalString('follow_up_on'),
            nextAction: $this->optionalString('next_action'),
            notes: $this->optionalString('notes'),
            cvId: $this->cvId(),
        );
    }
}
