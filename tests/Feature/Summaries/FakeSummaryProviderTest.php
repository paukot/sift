<?php

namespace Tests\Feature\Summaries;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Domain\InputSegment;
use App\Modules\Summaries\Domain\SummaryProviderNotConfigured;
use App\Modules\Summaries\Infrastructure\Fake\FakeSummaryProvider;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Contracts\SummaryProviderContractTest;

class FakeSummaryProviderTest extends SummaryProviderContractTest
{
    protected function provider(): SummaryProvider
    {
        return $this->app->make(SummaryProvider::class);
    }

    protected function makeNextCallFail(bool $retryable): void
    {
        $this->app->make(FakeSummaryProvider::class)->failNextCalls(1, $retryable);
    }

    public function test_the_fake_is_bound_by_default_in_the_testing_environment(): void
    {
        $this->assertTrue(config('sift.fakes.gemini'));
        $this->assertSame($this->app->make(SummaryProvider::class), $this->app->make(SummaryProvider::class));
        $this->assertInstanceOf(FakeSummaryProvider::class, $this->app->make(SummaryProvider::class));
    }

    public function test_the_same_input_gives_the_same_output(): void
    {
        $request = $this->request("Backend   developer\tPHP");
        $sameWithOtherWhitespace = $this->request('Backend developer PHP');

        $this->assertEquals($this->provider()->summarize($request), $this->provider()->summarize($sameWithOtherWhitespace));
        $this->assertSame($request->inputHash(), $sameWithOtherWhitespace->inputHash());
    }

    public function test_the_output_is_keyed_by_the_input_hash_and_does_not_echo_the_text(): void
    {
        $text = 'Confidential job description with salary 25000 PLN';

        $result = $this->provider()->summarize($this->request($text));

        $this->assertStringContainsString(substr($result->inputHash, 0, 12), $result->output);
        $this->assertStringNotContainsString('Confidential', $result->output);
        $this->assertSame(FakeSummaryProvider::MODEL, $result->model);
    }

    public function test_the_language_and_schema_version_are_part_of_the_input_identity(): void
    {
        $line = [new InputSegment('paragraph:1', 'Same text')];
        $english = new SummaryRequest($line, 'en');
        $polish = new SummaryRequest($line, 'pl');
        $nextSchema = new SummaryRequest($line, 'en', 2);

        $this->assertNotSame($english->inputHash(), $polish->inputHash());
        $this->assertNotSame($english->inputHash(), $nextSchema->inputHash());
    }

    public function test_only_hashes_are_remembered_never_the_text(): void
    {
        $fake = $this->app->make(FakeSummaryProvider::class);
        $request = $this->request('Do not keep this text');

        $fake->summarize($request);

        $this->assertSame([$request->inputHash()], $fake->requestedHashes());
    }

    public function test_it_makes_no_http_request(): void
    {
        Http::fake();

        $this->provider()->summarize($this->request('Any text'));

        Http::assertNothingSent();
    }

    public function test_resolving_the_provider_with_the_fake_disabled_fails_clearly(): void
    {
        config(['sift.fakes.gemini' => false]);

        $this->expectException(SummaryProviderNotConfigured::class);
        $this->expectExceptionMessage('SIFT_FAKE_GEMINI');

        $this->app->make(SummaryProvider::class);
    }

    public function test_invalid_requests_are_rejected(): void
    {
        foreach ([
            fn () => new SummaryRequest([]),
            fn () => new InputSegment('paragraph:1', '   '),
            fn () => $this->request(str_repeat('a', SummaryRequest::MAX_TEXT_LENGTH)),
            fn () => new SummaryRequest([new InputSegment('paragraph:1', 'text')], 'english'),
            fn () => new SummaryRequest([new InputSegment('paragraph:1', 'text')], 'en', 0),
        ] as $build) {
            try {
                $build();
                $this->fail('The request must be rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
