<?php

namespace App\Modules\Summaries\Infrastructure\Gemini;

use App\Modules\Summaries\Domain\SummaryUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Sole outbound HTTP client of the Summaries module: HTTPS to the Gemini API
 * host only, no redirects, key in a header and never in the URL. Failure
 * messages carry the status alone, because Gemini's error text can quote the
 * request.
 */
final readonly class GeminiHttpClient
{
    private const ALLOWED_HOST = 'generativelanguage.googleapis.com';

    public function __construct(
        private string $apiBase,
        private string $apiKey,
        private int $timeoutSeconds,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     *
     * @throws SummaryUnavailable
     */
    public function generateContent(string $model, array $payload): array
    {
        $url = rtrim($this->apiBase, '/').'/models/'.rawurlencode($model).':generateContent';
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== self::ALLOWED_HOST) {
            throw new SummaryUnavailable('The Gemini API base URL must be HTTPS on '.self::ALLOWED_HOST.'.', retryable: false);
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout($this->timeoutSeconds)
                ->withoutRedirecting()
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->acceptJson()
                ->asJson()
                ->post($url, $payload);
        } catch (ConnectionException) {
            throw new SummaryUnavailable('The Gemini API could not be reached.', retryable: true);
        }

        if (! $response->successful()) {
            throw new SummaryUnavailable(
                "The Gemini API answered with status {$response->status()}.",
                retryable: $response->status() === 429 || $response->serverError(),
                retryAfterSeconds: $this->retryAfter($response),
            );
        }

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * From the Retry-After header, or from the RetryInfo detail that Google
     * APIs put in quota errors (`"retryDelay": "30s"`).
     */
    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        if (ctype_digit($header)) {
            return (int) $header;
        }

        $details = $response->json('error.details');

        foreach (is_array($details) ? $details : [] as $detail) {
            if (is_array($detail) && is_string($detail['retryDelay'] ?? null) && preg_match('/^(\d+)/', $detail['retryDelay'], $match) === 1) {
                return (int) $match[1];
            }
        }

        return null;
    }
}
