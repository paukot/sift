<?php

namespace App\Modules\Summaries\Infrastructure\Fake;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Application\Data\SummaryResult;
use App\Modules\Summaries\Domain\SummaryUnavailable;

/**
 * Stand-in for Gemini in local development and tests. It needs no key and
 * makes no network call. The output depends only on the input hash, so the
 * same request always gives the same structured result, and it never repeats
 * the input text. Tests can make the next calls fail like an unavailable
 * provider.
 */
final class FakeSummaryProvider implements SummaryProvider
{
    public const PROVIDER = 'fake';

    public const MODEL = 'fake-gemini-1';

    public const PROMPT_VERSION = 'fake-prompt-1';

    private int $failuresLeft = 0;

    private bool $failureIsRetryable = true;

    /** @var list<string> */
    private array $requestedHashes = [];

    public function summarize(SummaryRequest $request): SummaryResult
    {
        $hash = $request->inputHash();
        $this->requestedHashes[] = $hash;

        if ($this->failuresLeft > 0) {
            $this->failuresLeft--;

            throw new SummaryUnavailable('The fake summary provider is set to fail.', $this->failureIsRetryable);
        }

        return new SummaryResult(
            provider: self::PROVIDER,
            model: self::MODEL,
            promptVersion: self::PROMPT_VERSION,
            schemaVersion: $request->schemaVersion,
            language: $request->language,
            inputHash: $hash,
            summary: 'Fake summary '.substr($hash, 0, 12).'.',
            concernsOrAmbiguities: ['Fake ambiguity '.substr($hash, 12, 6)],
            confidence: ['low', 'medium', 'high'][intval($hash[0], 16) % 3],
            inputTokens: intval(substr($hash, 6, 2), 16) + 1,
            outputTokens: 40,
        );
    }

    /**
     * Make the next calls throw SummaryUnavailable.
     */
    public function failNextCalls(int $count, bool $retryable = true): void
    {
        $this->failuresLeft = max(0, $count);
        $this->failureIsRetryable = $retryable;
    }

    /**
     * Input hashes of every call so far, failed ones included. Never the text.
     *
     * @return list<string>
     */
    public function requestedHashes(): array
    {
        return $this->requestedHashes;
    }
}
