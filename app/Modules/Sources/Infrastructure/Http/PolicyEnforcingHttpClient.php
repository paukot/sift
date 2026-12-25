<?php

namespace App\Modules\Sources\Infrastructure\Http;

use App\Modules\Sources\Application\ConcurrencyLimiter;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Data\SourceResponse;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;
use App\Shared\Http\BoundedMemoryStream;
use App\Shared\Http\ResponseGuard;
use App\Shared\Http\ResponseLimits;
use App\Shared\Http\ResponseRejectedException;
use App\Shared\Http\ResponseRejectionReason;
use App\Shared\Http\SafeUrl;
use App\Shared\Http\UnsafeUrlException;
use App\Shared\Http\UrlGuard;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The single place where source requests leave the application (docs/04,
 * section 3; docs/09, section 3). Every hop of a request, including each
 * redirect, passes in this order:
 *
 *  1. the effective policy is read fresh and PolicyGate decides (status, source
 *     switch, review expiry, method, host, paths, rate) - PolicyBlocked is
 *     thrown before any network I/O;
 *  2. UrlGuard rejects unsafe schemes, credentials and non-public addresses;
 *  3. a concurrency slot is taken;
 *  4. the request is sent without automatic redirects, with the configured
 *     timeouts and user agent, and the response limits are applied.
 *
 * Responses are then classified into SourceFailure subclasses.
 */
final class PolicyEnforcingHttpClient implements SourceHttpClient
{
    private const RETRY_AFTER_CAP_SECONDS = 86400;

    /**
     * @param  array<string, scalar|null>  $logContext
     */
    public function __construct(
        private readonly string $sourceCode,
        private readonly GetEffectivePolicy $effectivePolicy,
        private readonly PolicyGate $gate,
        private readonly ConcurrencyLimiter $concurrency,
        private readonly UrlGuard $urlGuard,
        private readonly ResponseGuard $responseGuard,
        private readonly ResponseLimits $limits,
        private readonly ChallengeDetector $challengeDetector,
        private readonly HttpFactory $http,
        private readonly Clock $clock,
        private readonly LoggerInterface $logger,
        private readonly string $userAgent,
        private readonly array $logContext = [],
        private readonly bool $ignorePollingWindow = false,
    ) {}

    public function get(string $url): SourceResponse
    {
        return $this->send('GET', $url);
    }

    public function send(string $method, string $url): SourceResponse
    {
        $method = strtoupper($method);
        $policy = ($this->effectivePolicy)($this->sourceCode);
        $current = $url;

        try {
            if ($policy === null) {
                throw new PolicyBlocked(DenialReason::StatusNotApproved, 'The source has no effective policy.', $this->sourceCode);
            }

            for ($redirects = 0; $redirects <= $this->limits->maxRedirects; $redirects++) {
                $safeUrl = $this->authorize($policy, $method, $current);
                [$response, $streamedBody] = $this->dispatch($policy, $method, $safeUrl);
                $location = $this->redirectLocation($response);

                if ($location === null) {
                    return $this->classify($response, $current, $streamedBody);
                }

                $current = $safeUrl->resolveReference($location);
            }

            throw new ResponseRejected(
                'The source redirected more often than allowed.',
                $this->sourceCode,
                ResponseRejectionReason::TooManyRedirects->value,
            );
        } catch (SourceFailure $failure) {
            $this->logFailure($failure, $method, $current);

            throw $failure;
        }
    }

    /**
     * @throws PolicyBlocked
     */
    private function authorize(SourcePolicy $policy, string $method, string $url): SafeUrl
    {
        $decision = $this->gate->authorize($policy, $method, $url, $this->ignorePollingWindow);

        if ($decision->reason !== null) {
            throw new PolicyBlocked($decision->reason, $decision->detail ?? 'The policy denied the request.', $this->sourceCode, $decision->retryAfterSeconds);
        }

        try {
            return $this->urlGuard->inspect($url);
        } catch (UnsafeUrlException $exception) {
            throw new PolicyBlocked(DenialReason::UnsafeUrl, 'The URL was rejected: '.$exception->reason->value.'.', $this->sourceCode);
        }
    }

    /**
     * @return array{0: Response, 1: string|null}
     *
     * @throws SourceFailure
     */
    private function dispatch(SourcePolicy $policy, string $method, SafeUrl $safeUrl): array
    {
        $holdSeconds = ($this->limits->timeoutSeconds + $this->limits->connectTimeoutSeconds) * 2;
        $slot = $this->concurrency->acquire($policy, $holdSeconds);

        if ($slot === null) {
            throw new PolicyBlocked(DenialReason::ConcurrencyLimited, 'The source concurrency limit is reached.', $this->sourceCode, 1);
        }

        $startedAt = hrtime(true);
        $sink = new BoundedMemoryStream($this->limits->maxBytes);

        try {
            $response = $this->http
                ->withUserAgent($this->userAgent)
                ->timeout($this->limits->timeoutSeconds)
                ->connectTimeout($this->limits->connectTimeoutSeconds)
                ->withoutRedirecting()
                ->withOptions([
                    'on_headers' => $this->checkHeaders(...),
                    'sink' => $sink,
                ])
                ->send($method, $safeUrl->url);
        } catch (ResponseRejectedException $rejection) {
            throw new ResponseRejected($rejection->getMessage(), $this->sourceCode, $rejection->reason->value, $rejection);
        } catch (ConnectionException $exception) {
            throw new RetryableTransport('The connection to the source failed.', $this->sourceCode, 'connection_failed', $exception);
        } catch (TransferException $exception) {
            $rejection = $this->findRejection($exception);

            if ($rejection !== null) {
                throw new ResponseRejected($rejection->getMessage(), $this->sourceCode, $rejection->reason->value, $exception);
            }

            throw new RetryableTransport('The request to the source failed.', $this->sourceCode, 'transfer_failed', $exception);
        } finally {
            $slot->release();
        }

        $this->logger->info('source.request.completed', $this->context([
            'method' => $method,
            'host' => $safeUrl->host,
            'path' => $safeUrl->path,
            'status' => $response->status(),
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
        ]));

        return [$response, $sink->writtenBytes() > 0 ? $sink->contents() : null];
    }

    /**
     * Guzzle on_headers hook: refuses an oversized or wrongly typed success
     * response before the body is downloaded. Public so it can be tested without
     * a real transfer; Laravel's fakes do not invoke Guzzle hooks.
     *
     * @throws ResponseRejectedException
     */
    public function checkHeaders(ResponseInterface $response): void
    {
        $length = $response->getHeaderLine('Content-Length');

        $this->responseGuard->assertHeadersAcceptable(
            $response->getStatusCode() < 300 ? $response->getHeaderLine('Content-Type') : null,
            ctype_digit($length) ? (int) $length : null,
        );
    }

    private function findRejection(Throwable $exception): ?ResponseRejectedException
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof ResponseRejectedException) {
                return $current;
            }
        }

        return null;
    }

    private function redirectLocation(Response $response): ?string
    {
        $status = $response->status();
        $location = $response->header('Location');

        if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
            return $location;
        }

        return null;
    }

    /**
     * @throws SourceFailure
     */
    private function classify(Response $response, string $finalUrl, ?string $streamedBody): SourceResponse
    {
        $status = $response->status();
        $headers = $this->headersOf($response);

        try {
            $body = $streamedBody ?? $this->responseGuard->readStreamWithinLimit($response->toPsrResponse()->getBody());
        } catch (ResponseRejectedException $exception) {
            throw new ResponseRejected($exception->getMessage(), $this->sourceCode, $exception->reason->value, $exception);
        }

        if ($status === 401 || $status === 403 || $this->challengeDetector->isChallenge($status, $headers, $body)) {
            throw new AccessBlocked('The source refused access or served a challenge page.', $this->sourceCode, 'http_'.$status);
        }

        if ($status === 429) {
            throw new RateLimited('The source rate limited the request.', $this->sourceCode, $this->retryAfterSeconds($headers['retry-after'] ?? null));
        }

        if ($status === 408 || $status === 425) {
            throw new RetryableTransport('The source asked to repeat the request later.', $this->sourceCode, 'http_'.$status);
        }

        if ($status >= 500) {
            throw new RetryableTransport(
                'The source answered with a server error.',
                $this->sourceCode,
                'http_'.$status,
                retryAfterSeconds: $this->retryAfterSeconds($headers['retry-after'] ?? null),
            );
        }

        $contentType = $headers['content-type'] ?? null;

        if ($status >= 200 && $status < 300) {
            $this->assertAcceptable($contentType, $body);
        }

        return new SourceResponse($status, $finalUrl, $contentType, $headers, $body);
    }

    /**
     * @throws ResponseRejected
     */
    private function assertAcceptable(?string $contentType, string $body): void
    {
        try {
            $this->responseGuard->assertHeadersAcceptable($contentType, null);
            $this->responseGuard->assertBodyAcceptable($body);
        } catch (ResponseRejectedException $exception) {
            throw new ResponseRejected($exception->getMessage(), $this->sourceCode, $exception->reason->value, $exception);
        }
    }

    /**
     * @return array<string, string>
     */
    private function headersOf(Response $response): array
    {
        $headers = [];

        foreach ($response->headers() as $name => $values) {
            $headers[strtolower((string) $name)] = $values[0] ?? '';
        }

        return $headers;
    }

    private function retryAfterSeconds(?string $header): ?int
    {
        if ($header === null || $header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            return min((int) $header, self::RETRY_AFTER_CAP_SECONDS);
        }

        $timestamp = strtotime($header);

        if ($timestamp === false) {
            return null;
        }

        return max(0, min($timestamp - $this->clock->now()->getTimestamp(), self::RETRY_AFTER_CAP_SECONDS));
    }

    private function logFailure(SourceFailure $failure, string $method, string $url): void
    {
        $parts = parse_url($url);

        $this->logger->warning('source.request.failed', $this->context([
            'method' => $method,
            'host' => is_array($parts) ? ($parts['host'] ?? null) : null,
            'path' => is_array($parts) ? ($parts['path'] ?? null) : null,
            'failure_category' => $failure->category()->value,
            'reason_code' => $failure->reasonCode,
            'retryable' => $failure->isRetryable(),
        ]));
    }

    /**
     * Log lines carry the source and any run or correlation identifiers, never
     * query strings, headers or bodies.
     *
     * @param  array<string, scalar|null>  $fields
     * @return array<string, scalar|null>
     */
    private function context(array $fields): array
    {
        return [...$this->logContext, 'source' => $this->sourceCode, ...$fields];
    }
}
