<?php

namespace App\Modules\Notifications\Presentation\Http\Requests;

use App\Modules\Notifications\Application\GetNotificationsOverview;
use App\Shared\Presentation\PageSize;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Which page of the delivery diagnostics the notifications page shows.
 */
final class NotificationsIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            PageSize::PARAMETER => PageSize::rules(),
        ];
    }

    public function pageNumber(): int
    {
        return $this->integer('page', 1);
    }

    public function pageSize(): int
    {
        return PageSize::resolve($this->validated(PageSize::PARAMETER), GetNotificationsOverview::OUTBOX_PER_PAGE);
    }
}
