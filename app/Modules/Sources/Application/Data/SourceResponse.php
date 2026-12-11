<?php

namespace App\Modules\Sources\Application\Data;

/**
 * A response that already passed the policy-enforcing client's checks: it is
 * not a block, a throttle or a server error, and respects the size and content
 * type limits. 3xx without a followable Location and 4xx other than 401, 403
 * and 429 (for example 404 or 410) are returned for the adapter to interpret.
 * The body is untrusted input.
 */
final readonly class SourceResponse
{
    /**
     * @param  array<string, string>  $headers  Lowercase header names mapped to the first value.
     */
    public function __construct(
        public int $status,
        public string $finalUrl,
        public ?string $contentType,
        public array $headers,
        public string $body,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
