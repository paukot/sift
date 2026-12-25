<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

final class TransitionJobStateRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'max:24'],
            'reason' => ['nullable', 'string', 'max:500'],
            'applied_on' => ['nullable', 'date_format:Y-m-d'],
            'applied_listing_id' => ['nullable', 'uuid'],
            'cv_id' => ['nullable', 'uuid'],
        ];
    }

    public function status(): string
    {
        return $this->string('status')->toString();
    }

    public function reason(): ?string
    {
        return $this->optionalString('reason');
    }

    public function appliedOn(): ?string
    {
        return $this->optionalString('applied_on');
    }

    public function appliedListingId(): ?string
    {
        return $this->optionalString('applied_listing_id');
    }
}
