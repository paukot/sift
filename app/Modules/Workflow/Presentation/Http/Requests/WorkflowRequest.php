<?php

namespace App\Modules\Workflow\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A change to the signed-in user's private workflow. The workflow always acts
 * for the signed-in user; no request names another one. Used as it is by the
 * actions that carry no input of their own, and extended by the rest.
 */
class WorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('operate-sources') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    public function userId(): string
    {
        return (string) $this->user()?->getKey();
    }

    protected function optionalString(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }
}
