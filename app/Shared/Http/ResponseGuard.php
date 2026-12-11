<?php

namespace App\Shared\Http;

/**
 * Enforces ResponseLimits on headers (before the body is read, when the client
 * supports it) and on the buffered body.
 */
final readonly class ResponseGuard
{
    public function __construct(private ResponseLimits $limits) {}

    /**
     * @throws ResponseRejectedException
     */
    public function assertHeadersAcceptable(?string $contentType, ?int $contentLength): void
    {
        if ($contentLength !== null && $contentLength > $this->limits->maxBytes) {
            throw new ResponseRejectedException(ResponseRejectionReason::TooLarge, 'The declared response size exceeds the limit.');
        }

        if ($contentType === null || $contentType === '') {
            return;
        }

        $mediaType = strtolower(trim(explode(';', $contentType)[0]));

        if (! in_array($mediaType, $this->limits->allowedContentTypes, true)) {
            throw new ResponseRejectedException(ResponseRejectionReason::ContentTypeNotAllowed, 'The response content type is not allowed.');
        }
    }

    /**
     * @throws ResponseRejectedException
     */
    public function assertBodyAcceptable(string $body): void
    {
        if (strlen($body) > $this->limits->maxBytes) {
            throw new ResponseRejectedException(ResponseRejectionReason::TooLarge, 'The response body exceeds the limit.');
        }
    }
}
