<?php

namespace App\Shared\Http;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * In-memory PSR-7 sink stream that aborts immediately when a response writes
 * more bytes than allowed, preventing an un-lengthed or chunked response from
 * being buffered past `ResponseLimits::$maxBytes`.
 */
final class BoundedMemoryStream implements StreamInterface
{
    private string $buffer = '';

    private int $position = 0;

    private bool $closed = false;

    public function __construct(private readonly int $maxBytes) {}

    public function writtenBytes(): int
    {
        return strlen($this->buffer);
    }

    public function contents(): string
    {
        return $this->buffer;
    }

    public function __toString(): string
    {
        return $this->buffer;
    }

    public function close(): void
    {
        $this->closed = true;
    }

    public function detach()
    {
        $this->closed = true;

        return null;
    }

    public function getSize(): ?int
    {
        return $this->closed ? null : strlen($this->buffer);
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function eof(): bool
    {
        return $this->position >= strlen($this->buffer);
    }

    public function isSeekable(): bool
    {
        return ! $this->closed;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        if ($this->closed) {
            throw new RuntimeException('Stream is closed.');
        }

        $target = match ($whence) {
            SEEK_SET => $offset,
            SEEK_CUR => $this->position + $offset,
            SEEK_END => strlen($this->buffer) + $offset,
            default => throw new RuntimeException('Unsupported seek mode.'),
        };

        $this->position = max(0, min($target, strlen($this->buffer)));
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return ! $this->closed;
    }

    public function write(string $string): int
    {
        if ($this->closed) {
            throw new RuntimeException('Stream is closed.');
        }

        $bytes = strlen($string);

        if (strlen($this->buffer) + $bytes > $this->maxBytes) {
            throw new ResponseRejectedException(
                ResponseRejectionReason::TooLarge,
                'The response body exceeds the streaming size limit.',
            );
        }

        $this->buffer .= $string;
        $this->position = strlen($this->buffer);

        return $bytes;
    }

    public function isReadable(): bool
    {
        return ! $this->closed;
    }

    public function read(int $length): string
    {
        if ($this->closed) {
            throw new RuntimeException('Stream is closed.');
        }

        if ($length <= 0 || $this->eof()) {
            return '';
        }

        $chunk = substr($this->buffer, $this->position, $length);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function getContents(): string
    {
        if ($this->closed) {
            throw new RuntimeException('Stream is closed.');
        }

        $rest = substr($this->buffer, $this->position);
        $this->position = strlen($this->buffer);

        return $rest;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }
}
