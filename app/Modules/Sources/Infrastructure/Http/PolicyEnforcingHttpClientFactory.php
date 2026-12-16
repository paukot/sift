<?php

namespace App\Modules\Sources\Infrastructure\Http;

use App\Modules\Sources\Application\ConcurrencyLimiter;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Shared\Clock\Clock;
use App\Shared\Http\ResponseGuard;
use App\Shared\Http\ResponseLimits;
use App\Shared\Http\UrlGuard;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

final readonly class PolicyEnforcingHttpClientFactory implements SourceHttpClientFactory
{
    public function __construct(
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private ConcurrencyLimiter $concurrency,
        private UrlGuard $urlGuard,
        private ResponseGuard $responseGuard,
        private ResponseLimits $limits,
        private ChallengeDetector $challengeDetector,
        private HttpFactory $http,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function forSource(string $sourceCode, array $logContext = [], ?int $maxResponseBytes = null, bool $ignorePollingWindow = false): SourceHttpClient
    {
        $limits = $this->limits;
        $responseGuard = $this->responseGuard;

        if ($maxResponseBytes !== null) {
            $hardCap = max(1, config()->integer('sift.http.hard_max_response_bytes', 10 * 1024 * 1024));
            $limits = $this->limits->withMaxBytes(min($maxResponseBytes, $hardCap));
            $responseGuard = new ResponseGuard($limits);
        }

        return new PolicyEnforcingHttpClient(
            sourceCode: $sourceCode,
            effectivePolicy: $this->effectivePolicy,
            gate: $this->gate,
            concurrency: $this->concurrency,
            urlGuard: $this->urlGuard,
            responseGuard: $responseGuard,
            limits: $limits,
            challengeDetector: $this->challengeDetector,
            http: $this->http,
            clock: $this->clock,
            logger: $this->logger,
            userAgent: config()->string('sift.http.user_agent'),
            logContext: $logContext,
            ignorePollingWindow: $ignorePollingWindow,
        );
    }
}
