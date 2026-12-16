<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

/**
 * Blocks a company picked from a listing (employer_id) or typed by name.
 */
final class BlockCompanyRequest extends WorkflowRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'employer_id' => ['nullable', 'uuid', 'required_without:name'],
            'name' => ['nullable', 'string', 'max:200', 'required_without:employer_id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.required_without' => 'Enter a company name.'];
    }

    public function tenantId(): string
    {
        return (string) $this->user()?->getAttribute('tenant_id');
    }

    public function employerId(): ?string
    {
        return $this->optionalString('employer_id');
    }

    public function companyName(): ?string
    {
        return $this->optionalString('name');
    }

    public function reason(): ?string
    {
        return $this->optionalString('reason');
    }
}
