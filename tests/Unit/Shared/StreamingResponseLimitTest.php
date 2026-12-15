<?php

namespace Tests\Unit\Shared;

use App\Shared\Http\BoundedMemoryStream;
use App\Shared\Http\ResponseGuard;
use App\Shared\Http\ResponseLimits;
use App\Shared\Http\ResponseRejectedException;
use App\Shared\Http\ResponseRejectionReason;
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

class StreamingResponseLimitTest extends TestCase
{
    public function test_bounded_memory_stream_aborts_when_limit_is_crossed(): void
    {
        $stream = new BoundedMemoryStream(10);

        $this->assertSame(6, $stream->write('hello '));
        $this->assertSame(6, $stream->writtenBytes());

        try {
            $stream->write('world!');
            $this->fail('Expected ResponseRejectedException.');
        } catch (ResponseRejectedException $exception) {
            $this->assertSame(ResponseRejectionReason::TooLarge, $exception->reason);
            $this->assertSame('hello ', $stream->contents(), 'Extra bytes must not be buffered.');
        }
    }

    public function test_read_stream_within_limit_stops_before_reading_trailing_chunks(): void
    {
        $guard = new ResponseGuard(new ResponseLimits(
            maxBytes: 10000,
            allowedContentTypes: ['text/html'],
            maxRedirects: 3,
            timeoutSeconds: 10,
            connectTimeoutSeconds: 5,
        ));

        $reads = 0;
        $stream = $this->chunkCountingStream(['aaaa', str_repeat('b', 6000), str_repeat('c', 5000), 'dddd'], function () use (&$reads): void {
            $reads++;
        });

        try {
            $guard->readStreamWithinLimit($stream);
            $this->fail('Expected ResponseRejectedException.');
        } catch (ResponseRejectedException $exception) {
            $this->assertSame(ResponseRejectionReason::TooLarge, $exception->reason);
            $this->assertSame(3, $reads, 'Reading must stop immediately after crossing 10,000 bytes.');
        }
    }

    public function test_guzzle_sink_aborts_transfer_mid_stream_before_consuming_remaining_chunks(): void
    {
        $reads = 0;
        $stream = $this->chunkCountingStream([str_repeat('a', 512), str_repeat('b', 512), str_repeat('c', 512)], function () use (&$reads): void {
            $reads++;
        });
        $sink = new BoundedMemoryStream(800);

        try {
            Utils::copyToStream($stream, $sink);
            $this->fail('Expected ResponseRejectedException.');
        } catch (Throwable $exception) {
            $this->assertInstanceOf(ResponseRejectedException::class, $exception);
            $this->assertSame(ResponseRejectionReason::TooLarge, $exception->reason);
            $this->assertSame(2, $reads, 'Third chunk must never be read.');
        }

        // Guzzle Client with MockHandler also propagates ResponseRejectedException from the sink.
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/xml'], str_repeat('x', 1024)),
        ]);
        $client = new Client(['handler' => HandlerStack::create($mock)]);

        try {
            $client->get('https://example.test/sitemap.xml', ['sink' => new BoundedMemoryStream(800)]);
            $this->fail('Expected ResponseRejectedException.');
        } catch (Throwable $exception) {
            $this->assertInstanceOf(ResponseRejectedException::class, $exception);
            $this->assertSame(ResponseRejectionReason::TooLarge, $exception->reason);
        }
    }

    /**
     * @param  list<string>  $chunks
     * @param  Closure(): void  $onRead
     */
    private function chunkCountingStream(array $chunks, Closure $onRead): StreamInterface
    {
        return new class($chunks, $onRead) implements StreamInterface
        {
            private int $index = 0;

            /**
             * @param  list<string>  $chunks
             * @param  Closure(): void  $onRead
             */
            public function __construct(private readonly array $chunks, private readonly Closure $onRead) {}

            public function __toString(): string
            {
                return implode('', $this->chunks);
            }

            public function close(): void {}

            public function detach()
            {
                return null;
            }

            public function getSize(): ?int
            {
                return null;
            }

            public function tell(): int
            {
                return $this->index;
            }

            public function eof(): bool
            {
                return $this->index >= count($this->chunks);
            }

            public function isSeekable(): bool
            {
                return false;
            }

            public function seek(int $offset, int $whence = SEEK_SET): void
            {
                throw new RuntimeException('Not seekable');
            }

            public function rewind(): void
            {
                throw new RuntimeException('Not seekable');
            }

            public function isWritable(): bool
            {
                return false;
            }

            public function write(string $string): int
            {
                throw new RuntimeException('Not writable');
            }

            public function isReadable(): bool
            {
                return true;
            }

            public function read(int $length): string
            {
                if ($this->eof()) {
                    return '';
                }

                ($this->onRead)();

                return $this->chunks[$this->index++];
            }

            public function getContents(): string
            {
                $out = '';

                while (! $this->eof()) {
                    $out .= $this->read(8192);
                }

                return $out;
            }

            public function getMetadata(?string $key = null): mixed
            {
                return $key === null ? [] : null;
            }
        };
    }
}
