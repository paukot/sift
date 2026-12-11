<?php

namespace Tests\Feature;

use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StrayRequestPreventionTest extends TestCase
{
    public function test_unfaked_outbound_requests_are_rejected(): void
    {
        $this->expectException(StrayRequestException::class);

        Http::get('https://example.invalid/');
    }

    public function test_faked_outbound_requests_are_allowed(): void
    {
        Http::fake(['https://example.invalid/*' => Http::response(['ok' => true])]);

        $this->assertTrue(Http::get('https://example.invalid/ping')->json('ok'));
    }
}
