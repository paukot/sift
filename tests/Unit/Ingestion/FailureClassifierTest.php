<?php

namespace Tests\Unit\Ingestion;

use App\Modules\Ingestion\Application\FailureClassifier;
use App\Modules\Ingestion\Domain\FailureDisposition;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Shared\Observability\RedactSensitiveData;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FailureClassifierTest extends TestCase
{
    private FailureClassifier $classifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->classifier = new FailureClassifier(new RedactSensitiveData);
    }

    public function test_parse_changed_is_non_retryable_quarantined_and_counts_as_parse_failure(): void
    {
        $disposition = $this->classifier->classify(new ParseChanged(
            'Missing selector https://example.test/job?secret=abc&utm_source=x',
            'just_join_it',
            'missing_jsonld',
            context: ['selector' => 'script[type="application/ld+json"]', 'description' => 'should be redacted'],
        ));

        $this->assertSame('parse_changed', $disposition->category);
        $this->assertSame('missing_jsonld', $disposition->code);
        $this->assertFalse($disposition->retryable);
        $this->assertFalse($disposition->stopsSource);
        $this->assertTrue($disposition->quarantine);
        $this->assertTrue($disposition->countsAsParseFailure);
        $this->assertSame(IngestionRunStatus::Partial, $disposition->runStatus);
        $this->assertSame(FailureDisposition::BREAKER_PARSE_FAILURE, $disposition->breakerImpact);
        $this->assertSame(FailureDisposition::HEALTH_DEGRADED, $disposition->healthImpact);
        $this->assertSame('Missing selector https://example.test/job', $disposition->sanitizedMessage);
        $this->assertSame('[redacted]', $disposition->context['description']);
        $this->assertSame('script[type="application/ld+json"]', $disposition->context['selector']);
    }

    public function test_invalid_domain_data_and_response_rejected_are_quarantined(): void
    {
        $invalid = $this->classifier->classify(new InvalidDomainData('Bad salary', 'just_join_it', 'salary_range_invalid'));
        $rejected = $this->classifier->classify(new ResponseRejected('Too big', 'just_join_it', 'too_large'));
        $conflict = $this->classifier->classify(ListingIdentityConflict::canonicalUrlTaken('s', 'e', 'https://example.test/a?secret=1'));

        foreach ([$invalid, $rejected, $conflict] as $disposition) {
            $this->assertFalse($disposition->retryable);
            $this->assertTrue($disposition->quarantine);
            $this->assertTrue($disposition->countsAsParseFailure);
            $this->assertSame(FailureDisposition::BREAKER_PARSE_FAILURE, $disposition->breakerImpact);
        }

        $this->assertSame('listing_identity_conflict', $conflict->code);
        $this->assertStringNotContainsString('example.test', $conflict->sanitizedMessage);
    }

    public function test_access_blocked_stops_source_and_opens_incident_without_quarantine(): void
    {
        $disposition = $this->classifier->classify(new AccessBlocked('HTTP 403', 'just_join_it', 'http_403'));

        $this->assertFalse($disposition->retryable);
        $this->assertTrue($disposition->stopsSource);
        $this->assertFalse($disposition->quarantine);
        $this->assertSame(IngestionRunStatus::Blocked, $disposition->runStatus);
        $this->assertSame(FailureDisposition::BREAKER_ACCESS_BLOCKED, $disposition->breakerImpact);
        $this->assertSame(FailureDisposition::HEALTH_INCIDENT, $disposition->healthImpact);
    }

    public function test_policy_blocked_distinguishes_transient_from_permanent(): void
    {
        $window = $this->classifier->classify(new PolicyBlocked(DenialReason::OutsidePollingWindow, 'Window closed', 'just_join_it', 300));
        $disabled = $this->classifier->classify(new PolicyBlocked(DenialReason::SourceDisabled, 'Disabled', 'just_join_it'));
        $forbidden = $this->classifier->classify(new PolicyBlocked(DenialReason::PathForbidden, 'Forbidden', 'just_join_it'));

        $this->assertTrue($window->retryable);
        $this->assertFalse($window->stopsSource);
        $this->assertSame(FailureDisposition::BREAKER_NONE, $window->breakerImpact);
        $this->assertSame(IngestionRunStatus::Cancelled, $window->runStatus);

        $this->assertFalse($disabled->retryable);
        $this->assertTrue($disabled->stopsSource);
        $this->assertSame(IngestionRunStatus::Cancelled, $disabled->runStatus);

        $this->assertFalse($forbidden->retryable);
        $this->assertTrue($forbidden->stopsSource);
        $this->assertSame(IngestionRunStatus::Blocked, $forbidden->runStatus);
        $this->assertSame(FailureDisposition::BREAKER_NONE, $forbidden->breakerImpact);
    }

    public function test_retryable_transport_rate_limit_and_unexpected_errors(): void
    {
        $transport = $this->classifier->classify(new RetryableTransport('Timeout', 'just_join_it', 'timeout'));
        $rateLimited = $this->classifier->classify(new RateLimited('Slow down', 'just_join_it', 60));
        $unexpected = $this->classifier->classify(new RuntimeException('Raw HTML body <html>secret</html>'));

        $this->assertTrue($transport->retryable);
        $this->assertFalse($transport->quarantine);
        $this->assertSame(FailureDisposition::BREAKER_RUN_FAILURE, $transport->breakerImpact);

        $this->assertTrue($rateLimited->retryable);
        $this->assertFalse($rateLimited->quarantine);

        $this->assertTrue($unexpected->retryable);
        $this->assertSame('unexpected', $unexpected->category);
        $this->assertStringNotContainsString('Raw HTML', $unexpected->sanitizedMessage);
        $this->assertStringContainsString(RuntimeException::class, $unexpected->sanitizedMessage);
    }
}
