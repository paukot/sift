<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class PolicyGateTest extends TestCase
{
    private FrozenClock $clock;

    private PolicyGate $gate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->gate = new PolicyGate($this->clock, $this->app->make(RateLimiter::class));
    }

    /**
     * @return array<string, array{SourcePolicyStatus}>
     */
    public static function statusesThatForbidNetworkAccess(): array
    {
        return [
            'unreviewed' => [SourcePolicyStatus::Unreviewed],
            'reviewing' => [SourcePolicyStatus::Reviewing],
            'suspended' => [SourcePolicyStatus::Suspended],
            'revoked' => [SourcePolicyStatus::Revoked],
        ];
    }

    #[DataProvider('statusesThatForbidNetworkAccess')]
    public function test_statuses_without_network_access_deny_every_request(SourcePolicyStatus $status): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(status: $status));

        $decision = $this->gate->authorize($policy, 'GET', 'https://fake-source.test/jobs/1');

        $this->assertTrue($decision->isDenied());
        $this->assertSame(DenialReason::StatusNotApproved, $decision->reason);
        Http::assertNothingSent();
    }

    public function test_approved_and_restricted_policies_allow_a_request_on_an_allowed_path(): void
    {
        foreach ([SourcePolicyStatus::Approved, SourcePolicyStatus::Restricted] as $status) {
            $policy = PolicyFixtures::policy(PolicyFixtures::terms(status: $status));

            $this->assertTrue($this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1')->isAllowed());
        }
    }

    public function test_a_policy_that_does_not_permit_automated_access_denies_requests(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(automatedAccess: false));

        $decision = $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1');

        $this->assertSame(DenialReason::StatusNotApproved, $decision->reason);
    }

    public function test_a_disabled_source_denies_requests_even_with_an_approved_policy(): void
    {
        $policy = PolicyFixtures::policy(enabled: false);

        $decision = $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1');

        $this->assertSame(DenialReason::SourceDisabled, $decision->reason);
    }

    public function test_an_expired_review_denies_requests(): void
    {
        $policy = PolicyFixtures::policy();

        $this->assertTrue($this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1')->isAllowed());

        $this->clock->travelTo('2027-03-11 00:00:00');
        $decision = $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1');

        $this->assertSame(DenialReason::ReviewExpired, $decision->reason);
    }

    public function test_a_policy_without_a_next_review_date_denies_requests(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(nextReviewAt: null));

        $decision = $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1');

        $this->assertSame(DenialReason::ReviewExpired, $decision->reason);
    }

    public function test_only_get_and_head_are_allowed(): void
    {
        $policy = PolicyFixtures::policy();

        $this->assertTrue($this->gate->evaluate($policy, 'head', 'https://fake-source.test/jobs/1')->isAllowed());

        foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $decision = $this->gate->evaluate($policy, $method, 'https://fake-source.test/jobs/1');

            $this->assertSame(DenialReason::MethodNotAllowed, $decision->reason, $method);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function urlsOnHostsThatAreNotAllowed(): array
    {
        return [
            'other host' => ['https://evil.test/jobs/1'],
            'subdomain of allowed host' => ['https://sub.fake-source.test/jobs/1'],
            'allowed host as a prefix' => ['https://fake-source.test.evil.test/jobs/1'],
            'credentials trick' => ['https://fake-source.test@evil.test/jobs/1'],
            'file scheme' => ['file:///etc/passwd'],
            'no host' => ['/jobs/1'],
        ];
    }

    #[DataProvider('urlsOnHostsThatAreNotAllowed')]
    public function test_a_host_outside_the_allowlist_is_denied(string $url): void
    {
        $decision = $this->gate->evaluate(PolicyFixtures::policy(), 'GET', $url);

        $this->assertSame(DenialReason::HostNotAllowed, $decision->reason);
    }

    public function test_a_forbidden_path_wins_over_an_allowlist_pattern_that_matches_it(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(
            allowedPaths: [new AllowedPath('fake-source.test', '/*')],
            forbiddenPaths: ['/api/*'],
        ));

        $this->assertTrue($this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1')->isAllowed());

        foreach (['/api/jobs', '/api/', '/%61pi/jobs', '/jobs/../api/jobs'] as $path) {
            $decision = $this->gate->evaluate($policy, 'GET', 'https://fake-source.test'.$path);

            $this->assertSame(DenialReason::PathForbidden, $decision->reason, $path);
        }
    }

    public function test_a_path_outside_the_allowlist_is_denied(): void
    {
        $decision = $this->gate->evaluate(PolicyFixtures::policy(), 'GET', 'https://fake-source.test/account');

        $this->assertSame(DenialReason::PathNotAllowed, $decision->reason);
    }

    public function test_an_empty_allowlist_allows_no_path(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(allowedPaths: []));

        $decision = $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1');

        $this->assertSame(DenialReason::PathNotAllowed, $decision->reason);
    }

    public function test_an_allowed_path_is_valid_only_on_its_own_host(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(
            allowedHosts: ['fake-source.test', 'cdn.fake-source.test'],
            allowedPaths: [new AllowedPath('cdn.fake-source.test', '/sitemaps/*')],
        ));

        $this->assertTrue($this->gate->evaluate($policy, 'GET', 'https://cdn.fake-source.test/sitemaps/a.xml')->isAllowed());
        $this->assertSame(
            DenialReason::PathNotAllowed,
            $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/sitemaps/a.xml')->reason,
        );
    }

    public function test_the_request_rate_is_limited_per_source(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(requestsPerMinute: 2));
        $otherSource = PolicyFixtures::policy(PolicyFixtures::terms(requestsPerMinute: 2), sourceCode: 'other_source');
        $url = 'https://fake-source.test/jobs/1';

        $this->assertTrue($this->gate->authorize($policy, 'GET', $url)->isAllowed());
        $this->assertTrue($this->gate->authorize($policy, 'GET', $url)->isAllowed());

        $decision = $this->gate->authorize($policy, 'GET', $url);

        $this->assertSame(DenialReason::RateLimited, $decision->reason);
        $this->assertGreaterThan(0, $decision->retryAfterSeconds);
        $this->assertTrue($this->gate->authorize($otherSource, 'GET', $url)->isAllowed());
    }

    public function test_a_denied_request_does_not_consume_the_rate_budget(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(requestsPerMinute: 1));

        $this->gate->authorize($policy, 'GET', 'https://evil.test/');
        $this->gate->authorize($policy, 'POST', 'https://fake-source.test/jobs/1');

        $this->assertTrue($this->gate->authorize($policy, 'GET', 'https://fake-source.test/jobs/1')->isAllowed());
    }

    public function test_a_policy_without_a_polling_window_is_open_at_any_time(): void
    {
        $this->clock->travelTo('2026-12-13 01:00:00');

        $this->assertTrue($this->gate->evaluateSource(PolicyFixtures::policy())->isAllowed());
    }

    public function test_inside_the_polling_window_requests_are_allowed(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(pollingWindow: PollingWindow::workingHours()));

        $this->assertTrue($this->gate->authorize($policy, 'GET', 'https://fake-source.test/jobs/1')->isAllowed());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function closedMoments(): array
    {
        return [
            'one minute before opening' => ['2026-12-11 06:59:00'],
            'closing minute' => ['2026-12-11 17:00:00'],
            'Saturday' => ['2026-12-12 12:00:00'],
            'Sunday night' => ['2026-12-13 23:30:00'],
        ];
    }

    #[DataProvider('closedMoments')]
    public function test_outside_the_polling_window_every_request_is_denied_with_a_retry_hint(string $at): void
    {
        $this->clock->travelTo($at);
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(pollingWindow: PollingWindow::workingHours()));

        foreach ([
            $this->gate->evaluateSource($policy),
            $this->gate->evaluate($policy, 'GET', 'https://fake-source.test/jobs/1'),
            $this->gate->authorize($policy, 'GET', 'https://fake-source.test/jobs/1'),
        ] as $decision) {
            $this->assertSame(DenialReason::OutsidePollingWindow, $decision->reason);
            $this->assertTrue($decision->reason->isTransient());
            $this->assertSame(
                PollingWindow::workingHours()->secondsUntilOpening(CarbonImmutable::parse($at, 'UTC')),
                $decision->retryAfterSeconds,
            );
        }
    }

    public function test_the_denial_names_the_window_and_the_next_opening_in_the_window_timezone(): void
    {
        $this->clock->travelTo('2026-12-11 17:00:00');
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(pollingWindow: PollingWindow::workingHours()));

        $decision = $this->gate->evaluateSource($policy);

        $this->assertSame(
            'The source is only polled Mon-Fri 08:00-18:00 Europe/Warsaw. The next opening is Mon 2026-12-14 08:00 Europe/Warsaw.',
            $decision->detail,
        );
        $this->assertSame(2 * 86400 + 14 * 3600, $decision->retryAfterSeconds);
    }

    public function test_a_closed_window_is_not_hidden_behind_a_url_level_denial(): void
    {
        $this->clock->travelTo('2026-12-12 12:00:00');
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(pollingWindow: PollingWindow::workingHours()));

        $this->assertSame(DenialReason::OutsidePollingWindow, $this->gate->evaluate($policy, 'POST', 'https://evil.test/')->reason);
    }

    public function test_status_and_kill_switch_denials_win_over_a_closed_window(): void
    {
        $this->clock->travelTo('2026-12-12 12:00:00');
        $window = PollingWindow::workingHours();

        $this->assertSame(
            DenialReason::StatusNotApproved,
            $this->gate->evaluateSource(PolicyFixtures::policy(PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, pollingWindow: $window)))->reason,
        );
        $this->assertSame(
            DenialReason::SourceDisabled,
            $this->gate->evaluateSource(PolicyFixtures::policy(PolicyFixtures::terms(pollingWindow: $window), enabled: false))->reason,
        );
        $this->assertSame(
            DenialReason::ReviewExpired,
            $this->gate->evaluateSource(PolicyFixtures::policy(PolicyFixtures::terms(nextReviewAt: new DateTimeImmutable('2026-12-01T00:00:00Z'), pollingWindow: $window)))->reason,
        );
    }

    public function test_a_denied_request_outside_the_window_does_not_consume_the_rate_budget(): void
    {
        $policy = PolicyFixtures::policy(PolicyFixtures::terms(requestsPerMinute: 1, pollingWindow: PollingWindow::workingHours()));
        $url = 'https://fake-source.test/jobs/1';

        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->gate->authorize($policy, 'GET', $url);
        $this->clock->travelTo('2026-12-14 08:00:00');

        $this->assertTrue($this->gate->authorize($policy, 'GET', $url)->isAllowed());
    }
}
