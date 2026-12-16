<?php

namespace App\Modules\Summaries\Infrastructure\Fake;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Application\Data\SummaryResult;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Domain\SummaryUnavailable;

/**
 * Stand-in for Gemini in local development and tests. It needs no key and
 * makes no network call. The output depends only on the input hash and the
 * line ids, so the same request always gives the same schema-valid result, and
 * it never repeats the input text. Tests can make the next calls fail or give
 * an arbitrary answer.
 */
final class FakeSummaryProvider implements SummaryProvider
{
    public const PROVIDER = 'fake';

    public const MODEL = 'fake-gemini-1';

    private int $failuresLeft = 0;

    private bool $failureIsRetryable = true;

    private ?string $nextOutput = null;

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

        $output = $this->nextOutput ?? $this->output($request, $hash);
        $this->nextOutput = null;

        return new SummaryResult(
            provider: self::PROVIDER,
            model: self::MODEL,
            promptVersion: SummaryContract::PROMPT_VERSION,
            schemaVersion: $request->schemaVersion,
            language: $request->language,
            inputHash: $hash,
            output: $output,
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

    public function answerNextWith(string $output): void
    {
        $this->nextOutput = $output;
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

    private function output(SummaryRequest $request, string $hash): string
    {
        $ids = $request->evidenceIds();
        $paragraphs = array_values(array_filter($ids, static fn (string $id): bool => str_starts_with($id, 'paragraph:')));

        return json_encode([
            'schemaVersion' => $request->schemaVersion,
            'language' => $request->language,
            'summary' => 'Fake summary '.substr($hash, 0, 12).'.',
            'responsibilities' => [['text' => 'Fake responsibility '.substr($hash, 12, 6), 'evidence' => [$paragraphs[0] ?? $ids[0]]]],
            'mustHaveSkills' => [],
            'niceToHaveSkills' => [],
            'domain' => ['value' => null, 'evidence' => []],
            'teamContext' => [],
            'languageRequirements' => [],
            'workArrangement' => ['text' => null, 'evidence' => []],
            'compensationFacts' => [],
            'recruitmentProcess' => [],
            'benefits' => [],
            'concernsOrAmbiguities' => ['Fake ambiguity '.substr($hash, 18, 6)],
            'questionsToAsk' => [],
            'unsupportedFields' => [],
            'confidence' => ['low', 'medium', 'high'][intval($hash[0], 16) % 3],
        ], JSON_THROW_ON_ERROR);
    }
}
