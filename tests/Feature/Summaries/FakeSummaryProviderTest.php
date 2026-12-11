<?php

namespace Tests\Feature\Summaries;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Data\SummaryRequest;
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
        $this->assertInstanceOf(FakeSummaryProvider::class, $this->app->make(SummaryProvider::class));
        $this->assertSame($this->app->make(SummaryProvider::class), $this->app->make(SummaryProvider::class));
    }

    public function test_the_same_input_gives_the_same_output(): void
    {
        $request = new SummaryRequest("Backend   developer\nPHP", 'en', 1, 1);
        $sameWithOtherWhitespace = new SummaryRequest('Backend developer PHP', 'en', 1, 1);

        $this->assertEquals($this->provider()->summarize($request), $this->provider()->summarize($sameWithOtherWhitespace));
        $this->assertSame($request->inputHash(), $sameWithOtherWhitespace->inputHash());
    }

    public function test_the_output_is_keyed_by_the_input_hash_and_does_not_echo_the_text(): void
    {
        $text = 'Confidential job description with salary 25000 PLN';

        $result = $this->provider()->summarize(new SummaryRequest($text));

        $this->assertStringContainsString(substr($result->inputHash, 0, 12), $result->summary);
        $this->assertStringNotContainsString('Confidential', $result->summary.implode(' ', $result->concernsOrAmbiguities));
        $this->assertSame(FakeSummaryProvider::MODEL, $result->model);
    }

    public function test_the_language_and_schema_version_are_part_of_the_input_identity(): void
    {
        $english = new SummaryRequest('Same text', 'en');
        $polish = new SummaryRequest('Same text', 'pl');
        $nextSchema = new SummaryRequest('Same text', 'en', 2);

        $this->assertNotSame($english->inputHash(), $polish->inputHash());
        $this->assertNotSame($english->inputHash(), $nextSchema->inputHash());
    }

    public function test_only_hashes_are_remembered_never_the_text(): void
    {
        $fake = $this->app->make(FakeSummaryProvider::class);
        $request = new SummaryRequest('Do not keep this text');

        $fake->summarize($request);

        $this->assertSame([$request->inputHash()], $fake->requestedHashes());
    }

    public function test_it_makes_no_http_request(): void
    {
        Http::fake();

        $this->provider()->summarize(new SummaryRequest('Any text'));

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
            fn () => new SummaryRequest('   '),
            fn () => new SummaryRequest(str_repeat('a', SummaryRequest::MAX_TEXT_LENGTH + 1)),
            fn () => new SummaryRequest('text', 'english'),
            fn () => new SummaryRequest('text', 'en', 0),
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
