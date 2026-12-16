<?php

namespace Tests\Contracts;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Domain\InputSegment;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Domain\SummaryOutputValidator;
use App\Modules\Summaries\Domain\SummaryUnavailable;
use Tests\TestCase;

/**
 * Behaviour every SummaryProvider must have, fake or real. A provider over HTTP
 * builds itself over Http::fake() responses in provider() and makes
 * makeNextCallFail() queue a quota, outage or rejection response.
 */
abstract class SummaryProviderContractTest extends TestCase
{
    abstract protected function provider(): SummaryProvider;

    /**
     * Make the provider's next call fail as an unavailable provider.
     */
    abstract protected function makeNextCallFail(bool $retryable): void;

    protected function request(string $description = 'Senior PHP developer. Laravel and PostgreSQL. Remote.'): SummaryRequest
    {
        return new SummaryRequest([new InputSegment('paragraph:1', $description)], 'en', 1, 3);
    }

    public function test_the_answer_passes_validation_and_is_tied_to_its_input(): void
    {
        $request = $this->request();

        $result = $this->provider()->summarize($request);

        $output = (new SummaryOutputValidator)->validate($result->output, SummaryContract::schema(), $request->evidenceIds());
        $this->assertNotSame('', trim($output['summary']));
        $this->assertSame($request->inputHash(), $result->inputHash);
        $this->assertSame($request->schemaVersion, $result->schemaVersion);
        $this->assertSame($request->language, $result->language);
        $this->assertNotSame('', $result->provider);
        $this->assertNotSame('', $result->model);
        $this->assertSame(SummaryContract::PROMPT_VERSION, $result->promptVersion);
        $this->assertGreaterThanOrEqual(0, $result->inputTokens);
        $this->assertGreaterThanOrEqual(0, $result->outputTokens);
    }

    public function test_different_inputs_have_different_hashes(): void
    {
        $first = $this->provider()->summarize($this->request('Backend developer, PHP.'));
        $second = $this->provider()->summarize($this->request('Frontend developer, React.'));

        $this->assertNotSame($first->inputHash, $second->inputHash);
    }

    public function test_an_unavailable_provider_raises_a_retryable_summary_unavailable(): void
    {
        $provider = $this->provider();
        $this->makeNextCallFail(retryable: true);

        try {
            $provider->summarize($this->request());
            $this->fail('An unavailable provider must raise SummaryUnavailable.');
        } catch (SummaryUnavailable $unavailable) {
            $this->assertTrue($unavailable->retryable);
        }
    }

    public function test_a_permanent_failure_is_marked_not_retryable(): void
    {
        $provider = $this->provider();
        $this->makeNextCallFail(retryable: false);

        try {
            $provider->summarize($this->request());
            $this->fail('A rejected request must raise SummaryUnavailable.');
        } catch (SummaryUnavailable $unavailable) {
            $this->assertFalse($unavailable->retryable);
        }
    }

    public function test_the_provider_recovers_after_a_failure(): void
    {
        $provider = $this->provider();
        $this->makeNextCallFail(retryable: true);

        try {
            $provider->summarize($this->request());
        } catch (SummaryUnavailable) {
            // Expected: the next call must work again.
        }

        $this->assertNotSame('', $provider->summarize($this->request())->output);
    }
}
