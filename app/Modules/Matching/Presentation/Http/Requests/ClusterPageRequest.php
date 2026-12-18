<?php

namespace App\Modules\Matching\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A vacancy's page. It may carry the feed query it was opened from, so the way back leads to the same filters and page.
 */
final class ClusterPageRequest extends FormRequest
{
    private const MAX_QUERY_LENGTH = 2000;

    public function authorize(): bool
    {
        return $this->user()?->can('use-sift') === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['feed' => ['nullable', 'string', 'max:'.self::MAX_QUERY_LENGTH]];
    }

    /**
     * The feed's own query as the page was opened from it. It only ever fills the feed route, so it can lead nowhere but the feed.
     *
     * @return array<int|string, mixed>
     */
    public function feedQuery(): array
    {
        $raw = $this->query('feed');

        if (! is_string($raw) || $raw === '' || strlen($raw) > self::MAX_QUERY_LENGTH) {
            return [];
        }

        parse_str($raw, $query);

        return $query;
    }
}
