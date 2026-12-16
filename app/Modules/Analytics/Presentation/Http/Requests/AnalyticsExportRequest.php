<?php

namespace App\Modules\Analytics\Presentation\Http\Requests;

use Illuminate\Validation\Rule;

final class AnalyticsExportRequest extends AnalyticsRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'chart' => ['required', 'string', 'regex:/^[a-z0-9_]{1,64}$/'],
            'format' => ['nullable', Rule::in(['csv', 'json'])],
        ];
    }
}
