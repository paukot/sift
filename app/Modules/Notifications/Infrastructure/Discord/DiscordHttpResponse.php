<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

/**
 * Plain response DTO returned by DiscordHttpClient so Illuminate HTTP types remain isolated.
 */
final readonly class DiscordHttpResponse
{
    /**
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(
        public int $status,
        public bool $successful,
        public array $body,
        public ?string $retryAfterHeader = null,
        public ?string $rateLimitResetAfterHeader = null,
    ) {}
}
