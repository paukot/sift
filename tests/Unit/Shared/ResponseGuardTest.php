<?php

namespace Tests\Unit\Shared;

use App\Shared\Http\ResponseGuard;
use App\Shared\Http\ResponseLimits;
use App\Shared\Http\ResponseRejectedException;
use App\Shared\Http\ResponseRejectionReason;
use PHPUnit\Framework\TestCase;

class ResponseGuardTest extends TestCase
{
    private function guard(int $maxBytes = 100): ResponseGuard
    {
        return new ResponseGuard(new ResponseLimits(
            maxBytes: $maxBytes,
            allowedContentTypes: ['text/html', 'application/json'],
            maxRedirects: 3,
            timeoutSeconds: 10,
            connectTimeoutSeconds: 5,
        ));
    }

    public function test_it_accepts_an_allowed_content_type_with_parameters(): void
    {
        $this->guard()->assertHeadersAcceptable('Text/HTML; charset=utf-8', 50);
        $this->guard()->assertBodyAcceptable(str_repeat('a', 100));

        $this->addToAssertionCount(1);
    }

    public function test_it_accepts_a_missing_content_type_header(): void
    {
        $this->guard()->assertHeadersAcceptable(null, null);

        $this->addToAssertionCount(1);
    }

    public function test_it_rejects_a_declared_length_over_the_limit(): void
    {
        try {
            $this->guard()->assertHeadersAcceptable('text/html', 101);
            $this->fail('The response should have been rejected.');
        } catch (ResponseRejectedException $exception) {
            $this->assertSame(ResponseRejectionReason::TooLarge, $exception->reason);
        }
    }

    public function test_it_rejects_a_disallowed_content_type(): void
    {
        try {
            $this->guard()->assertHeadersAcceptable('application/octet-stream', 10);
            $this->fail('The response should have been rejected.');
        } catch (ResponseRejectedException $exception) {
            $this->assertSame(ResponseRejectionReason::ContentTypeNotAllowed, $exception->reason);
        }
    }

    public function test_it_rejects_a_body_over_the_limit(): void
    {
        try {
            $this->guard()->assertBodyAcceptable(str_repeat('a', 101));
            $this->fail('The response should have been rejected.');
        } catch (ResponseRejectedException $exception) {
            $this->assertSame(ResponseRejectionReason::TooLarge, $exception->reason);
        }
    }
}
