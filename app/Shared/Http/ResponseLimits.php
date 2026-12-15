<?php

namespace App\Shared\Http;

/**
 * Typed limits applied to every outbound response (docs/09, section 2).
 */
final readonly class ResponseLimits
{
    /**
     * @param  list<string>  $allowedContentTypes  Lowercase media types without parameters.
     */
    public function __construct(
        public int $maxBytes,
        public array $allowedContentTypes,
        public int $maxRedirects,
        public int $timeoutSeconds,
        public int $connectTimeoutSeconds,
    ) {}

    public static function fromConfig(): self
    {
        /** @var list<string> $contentTypes */
        $contentTypes = config()->array('sift.http.allowed_content_types');

        return new self(
            maxBytes: config()->integer('sift.http.max_response_bytes'),
            allowedContentTypes: $contentTypes,
            maxRedirects: config()->integer('sift.http.max_redirects'),
            timeoutSeconds: config()->integer('sift.http.timeout_seconds'),
            connectTimeoutSeconds: config()->integer('sift.http.connect_timeout_seconds'),
        );
    }

    public function withMaxBytes(int $maxBytes): self
    {
        return new self(
            maxBytes: $maxBytes,
            allowedContentTypes: $this->allowedContentTypes,
            maxRedirects: $this->maxRedirects,
            timeoutSeconds: $this->timeoutSeconds,
            connectTimeoutSeconds: $this->connectTimeoutSeconds,
        );
    }
}
