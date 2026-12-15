<?php

namespace App\Shared\Http;

use Psr\Http\Message\StreamInterface;

/**
 * Enforces ResponseLimits on headers (before the body is read, when the client
 * supports it) and on streamed or buffered bodies.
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

    /**
     * Read a PSR-7 body stream in bounded chunks and abort as soon as the limit
     * is crossed, without consuming trailing chunks.
     *
     * @throws ResponseRejectedException
     */
    public function readStreamWithinLimit(StreamInterface $stream): string
    {
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $buffer = '';
        $total = 0;

        while (! $stream->eof()) {
            $chunk = $stream->read(8192);

            if ($chunk === '') {
                break;
            }

            $total += strlen($chunk);

            if ($total > $this->limits->maxBytes) {
                throw new ResponseRejectedException(ResponseRejectionReason::TooLarge, 'The response body exceeds the streaming size limit.');
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }
}
