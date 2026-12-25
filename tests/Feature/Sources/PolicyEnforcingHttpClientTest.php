<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\ConcurrencyLimiter;
use App\Modules\Sources\Application\Contracts\SourceHttpClient;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\FailureCategory;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Http\PolicyEnforcingHttpClient;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use App\Shared\Http\HostResolver;
use App\Shared\Http\ResponseRejectedException;
use App\Shared\Http\ResponseRejectionReason;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\Support\RecordingLogger;
use Tests\TestCase;

class PolicyEnforcingHttpClientTest extends TestCase
{
    use RefreshDatabase;

    private const JOB_URL = 'https://fake-source.test/jobs/1';

    private FrozenClock $clock;

    private FakeHostResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->resolver = new FakeHostResolver;
        $this->app->instance(Clock::class, $this->clock);
        $this->app->instance(HostResolver::class, $this->resolver);

        Source::factory()->enabled()->create(['code' => 'test_source']);
        $this->publishPolicy();
    }

    private function publishPolicy(?SourcePolicyStatus $status = null, int $requestsPerMinute = 100): void
    {
        $this->app->make(PublishSourcePolicyVersion::class)('test_source', PolicyFixtures::terms(
            status: $status ?? SourcePolicyStatus::Approved,
            allowedHosts: ['fake-source.test', 'cdn.fake-source.test'],
            allowedPaths: [
                new AllowedPath('fake-source.test', '/jobs/*'),
                new AllowedPath('fake-source.test', '/sitemap.xml'),
                new AllowedPath('cdn.fake-source.test', '/files/*'),
            ],
            requestsPerMinute: $requestsPerMinute,
        ));
    }

    private function client(): SourceHttpClient
    {
        return $this->app->make(SourceHttpClientFactory::class)->forSource('test_source');
    }

    private function failureOf(callable $request): SourceFailure
    {
        try {
            $request();
        } catch (SourceFailure $failure) {
            return $failure;
        }

        $this->fail('Expected a classified SourceFailure.');
    }

    public function test_an_allowed_request_is_sent_with_the_configured_user_agent_and_returned(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

        $response = $this->client()->get(self::JOB_URL);

        $this->assertSame(200, $response->status);
        $this->assertTrue($response->isSuccessful());
        $this->assertSame('<html>ok</html>', $response->body);
        $this->assertSame('text/html; charset=utf-8', $response->contentType);
        $this->assertSame(self::JOB_URL, $response->finalUrl);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === self::JOB_URL
            && $request->hasHeader('User-Agent', config()->string('sift.http.user_agent')));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function deniedRequests(): array
    {
        return [
            'host not allowed' => ['GET', 'https://evil.test/jobs/1'],
            'forbidden path' => ['GET', 'https://fake-source.test/api/jobs'],
            'path outside the allowlist' => ['GET', 'https://fake-source.test/account'],
            'method not allowed' => ['POST', self::JOB_URL],
            'file scheme' => ['GET', 'file:///etc/passwd'],
            'credentials in url' => ['GET', 'https://user:pass@fake-source.test/jobs/1'],
        ];
    }

    #[DataProvider('deniedRequests')]
    public function test_a_denied_request_throws_before_any_network_io(string $method, string $url): void
    {
        Http::fake();

        $failure = $this->failureOf(fn () => $this->client()->send($method, $url));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(FailureCategory::PolicyBlocked, $failure->category());
        $this->assertFalse($failure->isRetryable());
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{SourcePolicyStatus}>
     */
    public static function statusesWithoutNetworkAccess(): array
    {
        return [
            'unreviewed' => [SourcePolicyStatus::Unreviewed],
            'reviewing' => [SourcePolicyStatus::Reviewing],
            'suspended' => [SourcePolicyStatus::Suspended],
            'revoked' => [SourcePolicyStatus::Revoked],
        ];
    }

    #[DataProvider('statusesWithoutNetworkAccess')]
    public function test_a_policy_status_without_network_access_sends_zero_requests(SourcePolicyStatus $status): void
    {
        Http::fake();
        $this->publishPolicy($status);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::StatusNotApproved, $failure->reason);
        Http::assertNothingSent();
    }

    public function test_an_expired_review_sends_zero_requests(): void
    {
        Http::fake();
        $this->clock->travelTo('2027-03-11 00:00:00');

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::ReviewExpired, $failure->reason);
        Http::assertNothingSent();
    }

    public function test_the_kill_switch_stops_a_client_that_already_exists(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $client = $this->client();

        $client->get(self::JOB_URL);
        $this->app->make(SetSourceEnabled::class)('test_source', false);
        $failure = $this->failureOf(fn () => $client->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::SourceDisabled, $failure->reason);
        Http::assertSentCount(1);
    }

    private function publishWorkingHoursPolicy(): void
    {
        $this->app->make(PublishSourcePolicyVersion::class)('test_source', PolicyFixtures::terms(
            allowedHosts: ['fake-source.test'],
            allowedPaths: [new AllowedPath('fake-source.test', '/jobs/*')],
            requestsPerMinute: 100,
            pollingWindow: PollingWindow::workingHours(),
        ));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function momentsOutsideTheWindow(): array
    {
        return [
            'one second before opening' => ['2026-12-11 06:59:59'],
            'closing minute' => ['2026-12-11 17:00:00'],
            'the middle of the night' => ['2026-12-11 23:30:00'],
            'Saturday midday' => ['2026-12-12 11:00:00'],
            'Sunday evening' => ['2026-12-13 19:00:00'],
        ];
    }

    #[DataProvider('momentsOutsideTheWindow')]
    public function test_outside_the_polling_window_nothing_is_sent_and_the_failure_is_retryable(string $at): void
    {
        Http::fake();
        $this->publishWorkingHoursPolicy();
        $this->clock->travelTo($at);

        foreach (['GET', 'HEAD'] as $method) {
            $failure = $this->failureOf(fn () => $this->client()->send($method, self::JOB_URL));

            $this->assertInstanceOf(PolicyBlocked::class, $failure);
            $this->assertSame(DenialReason::OutsidePollingWindow, $failure->reason);
            $this->assertSame('outside_polling_window', $failure->reasonCode);
            $this->assertTrue($failure->isRetryable());
            $this->assertSame(FailureCategory::PolicyBlocked, $failure->category());
            $this->assertGreaterThan(0, $failure->retryAfterSeconds);
        }

        Http::assertNothingSent();
    }

    public function test_the_window_opens_at_eight_local_and_closes_at_eighteen_local(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $this->publishWorkingHoursPolicy();

        foreach (['2026-12-11 07:00:00' => true, '2026-12-11 16:59:59' => true, '2026-12-11 17:00:00' => false, '2026-07-15 05:59:59' => false, '2026-07-15 06:00:00' => true] as $at => $allowed) {
            $this->clock->travelTo($at);

            if ($allowed) {
                $this->assertSame('ok', $this->client()->get(self::JOB_URL)->body, $at);

                continue;
            }

            $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

            $this->assertInstanceOf(PolicyBlocked::class, $failure, $at);
            $this->assertSame(DenialReason::OutsidePollingWindow, $failure->reason, $at);
        }

        Http::assertSentCount(3);
    }

    public function test_a_redirect_hop_that_crosses_the_closing_minute_is_blocked(): void
    {
        $this->publishWorkingHoursPolicy();
        $this->clock->travelTo('2026-12-11 16:59:59');
        Http::fake(function (Request $request) {
            $this->clock->travelTo('2026-12-11 17:00:00');

            return Http::response('', 302, ['Location' => '/jobs/2']);
        });

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::OutsidePollingWindow, $failure->reason);
        Http::assertSentCount(1);
    }

    public function test_a_source_without_a_polling_window_is_reachable_at_night(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $this->clock->travelTo('2026-12-13 02:00:00');

        $this->assertSame('ok', $this->client()->get(self::JOB_URL)->body);
    }

    public function test_a_source_without_a_policy_sends_zero_requests(): void
    {
        Http::fake();
        Source::factory()->enabled()->create(['code' => 'bare_source']);

        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('bare_source');
        $unknown = $this->app->make(SourceHttpClientFactory::class)->forSource('unknown_source');

        foreach ([$client, $unknown] as $candidate) {
            $failure = $this->failureOf(fn () => $candidate->get(self::JOB_URL));

            $this->assertInstanceOf(PolicyBlocked::class, $failure);
        }

        Http::assertNothingSent();
    }

    public function test_a_host_resolving_to_a_private_address_is_blocked_before_any_request(): void
    {
        Http::fake();
        $this->resolver->map('fake-source.test', ['10.0.0.8']);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::UnsafeUrl, $failure->reason);
        Http::assertNothingSent();
    }

    public function test_an_allowed_redirect_is_followed_and_each_hop_is_revalidated(): void
    {
        Http::fake([
            'fake-source.test/jobs/1' => Http::response('', 302, ['Location' => '/jobs/2']),
            'fake-source.test/jobs/2' => Http::response('moved here', 200, ['Content-Type' => 'text/plain']),
        ]);

        $response = $this->client()->get(self::JOB_URL);

        $this->assertSame('moved here', $response->body);
        $this->assertSame('https://fake-source.test/jobs/2', $response->finalUrl);
        Http::assertSentCount(2);
    }

    /**
     * @return array<string, array{string, DenialReason}>
     */
    public static function redirectTargetsThatMustBeBlocked(): array
    {
        return [
            'host outside the allowlist' => ['https://evil.test/jobs/1', DenialReason::HostNotAllowed],
            'loopback address' => ['http://127.0.0.1/jobs/1', DenialReason::HostNotAllowed],
            'forbidden path on the same host' => ['/api/secret', DenialReason::PathForbidden],
            'path outside the allowlist' => ['/account', DenialReason::PathNotAllowed],
            'non http scheme' => ['file:///etc/passwd', DenialReason::HostNotAllowed],
            'allowed host that resolves privately' => ['https://cdn.fake-source.test/files/a', DenialReason::UnsafeUrl],
        ];
    }

    #[DataProvider('redirectTargetsThatMustBeBlocked')]
    public function test_a_redirect_to_a_target_the_policy_does_not_allow_is_blocked_mid_chain(string $location, DenialReason $expected): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => $location])]);
        $this->resolver->map('cdn.fake-source.test', ['192.168.0.9']);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame($expected, $failure->reason);
        Http::assertSentCount(1);
    }

    public function test_redirects_beyond_the_limit_are_rejected(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('', 302, ['Location' => '/jobs/next'])]);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(ResponseRejected::class, $failure);
        $this->assertSame(ResponseRejectionReason::TooManyRedirects->value, $failure->reasonCode);
        Http::assertSentCount(config()->integer('sift.http.max_redirects') + 1);
    }

    /**
     * @return array<int|string, array{int, array<string, string>, string, class-string<SourceFailure>, bool}>
     */
    public static function classifiedResponses(): array
    {
        $html = ['Content-Type' => 'text/html'];

        return [
            '401' => [401, $html, 'login', AccessBlocked::class, false],
            '403' => [403, $html, 'forbidden', AccessBlocked::class, false],
            '408' => [408, $html, 'timeout', RetryableTransport::class, true],
            '425' => [425, $html, 'too early', RetryableTransport::class, true],
            '429' => [429, $html, 'slow down', RateLimited::class, true],
            '500' => [500, $html, 'oops', RetryableTransport::class, true],
            '503' => [503, $html, 'unavailable', RetryableTransport::class, true],
            'cloudflare interstitial with 200' => [200, $html, '<html><title>Just a moment...</title></html>', AccessBlocked::class, false],
            'cloudflare mitigation header' => [200, ['cf-mitigated' => 'challenge'] + $html, 'x', AccessBlocked::class, false],
            'captcha widget on an error page' => [503, $html, '<div class="g-recaptcha"></div>', AccessBlocked::class, false],
        ];
    }

    /**
     * @param  array<string, string>  $headers
     * @param  class-string<SourceFailure>  $expectedClass
     */
    #[DataProvider('classifiedResponses')]
    public function test_responses_are_classified_into_failures(int $status, array $headers, string $body, string $expectedClass, bool $retryable): void
    {
        Http::fake(['fake-source.test/*' => Http::response($body, $status, $headers)]);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf($expectedClass, $failure);
        $this->assertSame($retryable, $failure->isRetryable());
        $this->assertSame('test_source', $failure->sourceCode);
    }

    public function test_a_rate_limited_response_carries_the_retry_after_hint(): void
    {
        Http::fake(['fake-source.test/*' => Http::sequence()
            ->push('', 429, ['Retry-After' => '30'])
            ->push('', 429, ['Retry-After' => 'Fri, 11 Dec 2026 12:01:30 GMT'])
            ->push('', 429, ['Retry-After' => '999999999'])
            ->push('', 429)]);
        $client = $this->client();

        $retryAfter = [];

        foreach (range(1, 4) as $ignored) {
            $failure = $this->failureOf(fn () => $client->get(self::JOB_URL));
            $this->assertInstanceOf(RateLimited::class, $failure);
            $retryAfter[] = $failure->retryAfterSeconds;
        }

        $this->assertSame([30, 90, 86400, null], $retryAfter);
    }

    public function test_a_server_error_carries_the_retry_after_hint_when_the_source_sends_one(): void
    {
        Http::fake(['fake-source.test/*' => Http::sequence()
            ->push('', 503, ['Retry-After' => '120'])
            ->push('', 503)]);
        $client = $this->client();

        $withHint = $this->failureOf(fn () => $client->get(self::JOB_URL));
        $withoutHint = $this->failureOf(fn () => $client->get(self::JOB_URL));

        $this->assertInstanceOf(RetryableTransport::class, $withHint);
        $this->assertSame(120, $withHint->retryAfterSeconds);
        $this->assertInstanceOf(RetryableTransport::class, $withoutHint);
        $this->assertNull($withoutHint->retryAfterSeconds);
    }

    public function test_a_missing_page_is_returned_for_the_adapter_to_interpret(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('gone', 404, ['Content-Type' => 'text/html'])]);

        $response = $this->client()->get(self::JOB_URL);

        $this->assertSame(404, $response->status);
        $this->assertFalse($response->isSuccessful());
    }

    public function test_a_captcha_widget_on_a_normal_page_is_not_treated_as_a_challenge(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('<form><div class="g-recaptcha"></div></form>', 200, ['Content-Type' => 'text/html'])]);

        $this->assertSame(200, $this->client()->get(self::JOB_URL)->status);
    }

    public function test_the_cloudflare_detection_script_on_a_normal_page_is_not_treated_as_a_challenge(): void
    {
        $html = '<html><body>Jobs<script src="/cdn-cgi/challenge-platform/scripts/jsd/main.js"></script></body></html>';
        Http::fake(['fake-source.test/*' => Http::response($html, 200, ['Content-Type' => 'text/html'])]);

        $this->assertSame(200, $this->client()->get(self::JOB_URL)->status);
    }

    public function test_the_cloudflare_challenge_script_on_an_error_page_is_a_challenge(): void
    {
        $html = '<html><script src="/cdn-cgi/challenge-platform/h/b/orchestrate/chl_page/v1"></script></html>';
        Http::fake(['fake-source.test/*' => Http::response($html, 503, ['Content-Type' => 'text/html'])]);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(AccessBlocked::class, $failure);
    }

    public function test_a_connection_failure_is_a_retryable_transport_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(RetryableTransport::class, $failure);
        $this->assertTrue($failure->isRetryable());
    }

    public function test_an_oversized_or_wrongly_typed_success_response_is_rejected(): void
    {
        config(['sift.http.max_response_bytes' => 10]);
        Http::fake([
            'fake-source.test/jobs/1' => Http::response(str_repeat('a', 11), 200, ['Content-Type' => 'text/plain']),
            'fake-source.test/jobs/2' => Http::response('tiny', 200, ['Content-Type' => 'application/octet-stream']),
        ]);
        $client = $this->client();

        $tooLarge = $this->failureOf(fn () => $client->get(self::JOB_URL));
        $wrongType = $this->failureOf(fn () => $client->get('https://fake-source.test/jobs/2'));

        $this->assertInstanceOf(ResponseRejected::class, $tooLarge);
        $this->assertSame(ResponseRejectionReason::TooLarge->value, $tooLarge->reasonCode);
        $this->assertInstanceOf(ResponseRejected::class, $wrongType);
        $this->assertSame(ResponseRejectionReason::ContentTypeNotAllowed->value, $wrongType->reasonCode);
        $this->assertFalse($tooLarge->isRetryable());
    }

    public function test_the_header_hook_refuses_oversized_and_wrongly_typed_responses_before_the_body_is_read(): void
    {
        config(['sift.http.max_response_bytes' => 100]);
        $client = $this->client();
        $this->assertInstanceOf(PolicyEnforcingHttpClient::class, $client);

        $client->checkHeaders(new PsrResponse(200, ['Content-Type' => 'text/html', 'Content-Length' => '50']));
        $client->checkHeaders(new PsrResponse(404, ['Content-Type' => 'application/octet-stream']));

        foreach ([
            [['Content-Type' => 'text/html', 'Content-Length' => '101'], ResponseRejectionReason::TooLarge],
            [['Content-Type' => 'application/zip'], ResponseRejectionReason::ContentTypeNotAllowed],
        ] as [$headers, $reason]) {
            try {
                $client->checkHeaders(new PsrResponse(200, $headers));
                $this->fail('The headers should have been rejected.');
            } catch (ResponseRejectedException $exception) {
                $this->assertSame($reason, $exception->reason);
            }
        }
    }

    public function test_the_header_check_is_attached_to_the_real_transfer_options(): void
    {
        $hook = null;
        Http::fake(function ($request, array $options) use (&$hook) {
            $hook = $options['on_headers'] ?? null;

            return Http::response('ok', 200, ['Content-Type' => 'text/plain']);
        });

        $this->client()->get(self::JOB_URL);

        $this->assertIsCallable($hook);
        $this->expectException(ResponseRejectedException::class);

        $hook(new PsrResponse(200, ['Content-Type' => 'application/zip']));
    }

    public function test_the_per_source_rate_limit_stops_requests_without_sending_them(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $this->publishPolicy(requestsPerMinute: 2);
        $client = $this->client();

        $client->get(self::JOB_URL);
        $client->get(self::JOB_URL);
        $failure = $this->failureOf(fn () => $client->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::RateLimited, $failure->reason);
        $this->assertTrue($failure->isRetryable());
        $this->assertGreaterThan(0, $failure->retryAfterSeconds);
        Http::assertSentCount(2);
    }

    public function test_the_concurrency_limit_blocks_a_request_while_every_slot_is_held(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $policy = $this->app->make(GetEffectivePolicy::class)('test_source');
        $this->assertNotNull($policy);
        $slot = $this->app->make(ConcurrencyLimiter::class)->acquire($policy, 30);
        $this->assertNotNull($slot);

        $failure = $this->failureOf(fn () => $this->client()->get(self::JOB_URL));

        $this->assertInstanceOf(PolicyBlocked::class, $failure);
        $this->assertSame(DenialReason::ConcurrencyLimited, $failure->reason);
        Http::assertNothingSent();

        $slot->release();

        $this->assertSame(200, $this->client()->get(self::JOB_URL)->status);
    }

    public function test_the_concurrency_slot_is_released_after_a_failed_request(): void
    {
        Http::fake(['fake-source.test/*' => Http::sequence()
            ->push('down', 503)
            ->push('ok', 200, ['Content-Type' => 'text/plain'])]);
        $client = $this->client();

        $this->failureOf(fn () => $client->get(self::JOB_URL));

        $this->assertSame(200, $client->get(self::JOB_URL)->status);
    }

    public function test_failures_are_logged_with_source_context_but_without_the_query_string(): void
    {
        $logger = new RecordingLogger;
        $this->app->instance(LoggerInterface::class, $logger);
        Http::fake();

        $this->failureOf(fn () => $this->client()->get('https://evil.test/jobs/1?token=secret'));

        $this->assertCount(1, $logger->records);
        $record = $logger->records[0];
        $this->assertSame('warning', $record['level']);
        $this->assertSame('source.request.failed', $record['message']);
        $this->assertSame('test_source', $record['context']['source']);
        $this->assertSame('evil.test', $record['context']['host']);
        $this->assertSame('policy_blocked', $record['context']['failure_category']);
        $this->assertStringNotContainsString('secret', json_encode($record, JSON_THROW_ON_ERROR));
    }
}
