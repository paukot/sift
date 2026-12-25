<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Domain\FailureDisposition;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\FailureCategory;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Shared\Http\UrlSanitizer;
use App\Shared\Observability\RedactSensitiveData;
use Throwable;

/**
 * Central mapping of every ingestion failure to its operational outcome
 * (docs/04, section 9):
 *
 * | Failure | Run / Task | Error row | Quarantine | Health | Breaker |
 * |---|---|---|---|---|---|
 * | AccessBlocked (401/403/CAPTCHA) | pause source, Blocked (a detail page: retry, pause after several in a row) | yes | no | Incident | access_blocked (open, probes again by itself) |
 * | PolicyBlocked (transient: rate/concurrency/window) | defer / retry | no | no | none | none |
 * | PolicyBlocked (one URL off the allowlist) | fail task / Blocked run | yes | no | Degraded | run_failure |
 * | PolicyBlocked (status, review expiry, disabled) | stop source, Blocked/Cancelled | yes | no | none | none |
 * | RateLimited (429) | defer / retry with hint | yes (poll) / defer (fetch) | no | Degraded if exhausted | run_failure if exhausted |
 * | RetryableTransport (timeout, 5xx) | retry with backoff | yes | no | Degraded if exhausted | run_failure if exhausted |
 * | ParseChanged (missing structure/selector) | fail listing/task, Partial/Failed | yes | yes | Degraded | parse_failure |
 * | InvalidDomainData (bad field value) | fail listing/task, Partial/Failed | yes | yes | Degraded | parse_failure |
 * | ResponseRejected (size/type/redirects) | fail listing/task, Partial/Failed | yes | yes | Degraded | parse_failure |
 * | ListingIdentityConflict | fail listing/task, Partial/Failed | yes | yes | Degraded | parse_failure |
 * | Unexpected Throwable | class only, retryable on task | yes | no | Degraded if exhausted | run_failure if exhausted |
 */
final readonly class FailureClassifier
{
    private const MAX_MESSAGE_LENGTH = 500;

    public function __construct(private RedactSensitiveData $redactor) {}

    public function classify(Throwable $error): FailureDisposition
    {
        if ($error instanceof AccessBlocked) {
            return new FailureDisposition(
                category: FailureCategory::AccessBlocked->value,
                code: $error->reasonCode ?? FailureCategory::AccessBlocked->value,
                retryable: false,
                stopsSource: true,
                quarantine: false,
                countsAsParseFailure: false,
                runStatus: IngestionRunStatus::Blocked,
                breakerImpact: FailureDisposition::BREAKER_ACCESS_BLOCKED,
                healthImpact: FailureDisposition::HEALTH_INCIDENT,
                sanitizedMessage: $this->sanitize($error->getMessage()),
            );
        }

        if ($error instanceof PolicyBlocked) {
            if ($error->isRetryable()) {
                return new FailureDisposition(
                    category: FailureCategory::PolicyBlocked->value,
                    code: $error->reason->value,
                    retryable: true,
                    stopsSource: false,
                    quarantine: false,
                    countsAsParseFailure: false,
                    runStatus: $error->reason === DenialReason::OutsidePollingWindow ? IngestionRunStatus::Cancelled : null,
                    breakerImpact: FailureDisposition::BREAKER_NONE,
                    healthImpact: FailureDisposition::HEALTH_NONE,
                    sanitizedMessage: $this->sanitize($error->getMessage()),
                );
            }

            return new FailureDisposition(
                category: FailureCategory::PolicyBlocked->value,
                code: $error->reason->value,
                retryable: false,
                stopsSource: true,
                quarantine: false,
                countsAsParseFailure: false,
                runStatus: $error->reason === DenialReason::SourceDisabled ? IngestionRunStatus::Cancelled : IngestionRunStatus::Blocked,
                breakerImpact: FailureDisposition::BREAKER_NONE,
                healthImpact: FailureDisposition::HEALTH_NONE,
                sanitizedMessage: $this->sanitize($error->getMessage()),
            );
        }

        if ($error instanceof RateLimited) {
            return new FailureDisposition(
                category: FailureCategory::RateLimited->value,
                code: $error->reasonCode ?? FailureCategory::RateLimited->value,
                retryable: true,
                stopsSource: false,
                quarantine: false,
                countsAsParseFailure: false,
                runStatus: IngestionRunStatus::Failed,
                breakerImpact: FailureDisposition::BREAKER_RUN_FAILURE,
                healthImpact: FailureDisposition::HEALTH_DEGRADED,
                sanitizedMessage: $this->sanitize($error->getMessage()),
            );
        }

        if ($error instanceof RetryableTransport) {
            return new FailureDisposition(
                category: FailureCategory::RetryableTransport->value,
                code: $error->reasonCode ?? FailureCategory::RetryableTransport->value,
                retryable: true,
                stopsSource: false,
                quarantine: false,
                countsAsParseFailure: false,
                runStatus: IngestionRunStatus::Failed,
                breakerImpact: FailureDisposition::BREAKER_RUN_FAILURE,
                healthImpact: FailureDisposition::HEALTH_DEGRADED,
                sanitizedMessage: $this->sanitize($error->getMessage()),
            );
        }

        if ($error instanceof ParseChanged) {
            return new FailureDisposition(
                category: FailureCategory::ParseChanged->value,
                code: $error->reasonCode ?? FailureCategory::ParseChanged->value,
                retryable: false,
                stopsSource: false,
                quarantine: true,
                countsAsParseFailure: true,
                runStatus: IngestionRunStatus::Partial,
                breakerImpact: FailureDisposition::BREAKER_PARSE_FAILURE,
                healthImpact: FailureDisposition::HEALTH_DEGRADED,
                sanitizedMessage: $this->sanitize($error->getMessage()),
                context: $this->redactor->redactContext($error->context),
            );
        }

        if ($error instanceof InvalidDomainData || $error instanceof ResponseRejected) {
            return new FailureDisposition(
                category: $error->category()->value,
                code: $error->reasonCode ?? $error->category()->value,
                retryable: false,
                stopsSource: false,
                quarantine: true,
                countsAsParseFailure: true,
                runStatus: IngestionRunStatus::Partial,
                breakerImpact: FailureDisposition::BREAKER_PARSE_FAILURE,
                healthImpact: FailureDisposition::HEALTH_DEGRADED,
                sanitizedMessage: $this->sanitize($error->getMessage()),
            );
        }

        if ($error instanceof ListingIdentityConflict) {
            return new FailureDisposition(
                category: FailureCategory::InvalidDomainData->value,
                code: 'listing_identity_conflict',
                retryable: false,
                stopsSource: false,
                quarantine: true,
                countsAsParseFailure: true,
                runStatus: IngestionRunStatus::Partial,
                breakerImpact: FailureDisposition::BREAKER_PARSE_FAILURE,
                healthImpact: FailureDisposition::HEALTH_DEGRADED,
                sanitizedMessage: 'The canonical URL belongs to another listing of this source.',
            );
        }

        if ($error instanceof SourceFailure) {
            return new FailureDisposition(
                category: $error->category()->value,
                code: $error->reasonCode ?? $error->category()->value,
                retryable: $error->isRetryable(),
                stopsSource: $error->category()->stopsSourceRun(),
                quarantine: false,
                countsAsParseFailure: false,
                runStatus: $error->category()->stopsSourceRun() ? IngestionRunStatus::Blocked : IngestionRunStatus::Failed,
                breakerImpact: $error->isRetryable() ? FailureDisposition::BREAKER_RUN_FAILURE : FailureDisposition::BREAKER_NONE,
                healthImpact: FailureDisposition::HEALTH_DEGRADED,
                sanitizedMessage: $this->sanitize($error->getMessage()),
            );
        }

        return new FailureDisposition(
            category: RecordIngestionError::UNEXPECTED_CATEGORY,
            code: 'unexpected_error',
            retryable: true,
            stopsSource: false,
            quarantine: false,
            countsAsParseFailure: false,
            runStatus: IngestionRunStatus::Failed,
            breakerImpact: FailureDisposition::BREAKER_RUN_FAILURE,
            healthImpact: FailureDisposition::HEALTH_DEGRADED,
            sanitizedMessage: 'An unexpected '.$error::class.' stopped the operation.',
        );
    }

    public function sanitize(string $message): string
    {
        $withoutQueries = UrlSanitizer::stripUrlsQueryStrings($this->redactor->scrub($message));
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $withoutQueries));

        return mb_strlen($clean) > self::MAX_MESSAGE_LENGTH ? mb_substr($clean, 0, self::MAX_MESSAGE_LENGTH - 1).'…' : $clean;
    }
}
