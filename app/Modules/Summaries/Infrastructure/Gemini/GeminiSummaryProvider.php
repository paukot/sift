<?php

namespace App\Modules\Summaries\Infrastructure\Gemini;

use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Application\Data\SummaryRequest;
use App\Modules\Summaries\Application\Data\SummaryResult;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Domain\SummaryUnavailable;

/**
 * Gemini `generateContent` with structured output. The request declares no
 * tools, so listing text has nothing to trigger. No sampling parameters are
 * sent: current Flash models deprecate them.
 */
final readonly class GeminiSummaryProvider implements SummaryProvider
{
    public const PROVIDER = 'gemini';

    /** Gemini does not enforce these while decoding; the application does. */
    private const UNENFORCED_KEYWORDS = ['maxLength', 'maxItems'];

    public function __construct(
        private GeminiHttpClient $client,
        private string $model,
        private int $maxOutputTokens,
    ) {}

    public function summarize(SummaryRequest $request): SummaryResult
    {
        $response = $this->client->generateContent($this->model, [
            'systemInstruction' => ['parts' => [['text' => SummaryContract::prompt()]]],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => "Output language: {$request->language}\n\nAdvertisement data:\n{$request->text()}"]],
            ]],
            'generationConfig' => [
                'maxOutputTokens' => $this->maxOutputTokens,
                'responseFormat' => ['text' => [
                    'mimeType' => 'APPLICATION_JSON',
                    'schema' => $this->decodingSchema(SummaryContract::schema()),
                ]],
            ],
        ]);

        return new SummaryResult(
            provider: self::PROVIDER,
            model: $this->model,
            promptVersion: SummaryContract::PROMPT_VERSION,
            schemaVersion: $request->schemaVersion,
            language: $request->language,
            inputHash: $request->inputHash(),
            output: $this->text($response),
            inputTokens: $this->tokens($response, 'promptTokenCount'),
            // Thinking tokens are billed as output.
            outputTokens: $this->tokens($response, 'candidatesTokenCount') + $this->tokens($response, 'thoughtsTokenCount'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $response
     *
     * @throws SummaryUnavailable when the model refused or was cut off; the same input would fare the same again
     */
    private function text(array $response): string
    {
        $candidate = is_array($response['candidates'][0] ?? null) ? $response['candidates'][0] : null;

        if ($candidate === null || ($candidate['finishReason'] ?? null) !== 'STOP') {
            throw new SummaryUnavailable('Gemini did not finish an answer.', retryable: false);
        }

        $text = '';

        foreach (is_array($candidate['content']['parts'] ?? null) ? $candidate['content']['parts'] : [] as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && ($part['thought'] ?? false) !== true) {
                $text .= $part['text'];
            }
        }

        return $text;
    }

    /**
     * @param  array<array-key, mixed>  $response
     */
    private function tokens(array $response, string $key): int
    {
        $count = $response['usageMetadata'][$key] ?? 0;

        return is_int($count) ? max(0, $count) : 0;
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @return array<array-key, mixed>
     */
    private function decodingSchema(array $schema): array
    {
        $clean = [];

        foreach ($schema as $key => $value) {
            if (in_array($key, self::UNENFORCED_KEYWORDS, true)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->decodingSchema($value) : $value;
        }

        return $clean;
    }
}
