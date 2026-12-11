<?php

namespace Tests\Support;

use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use DateTimeImmutable;

/**
 * Builds policy values for tests. The defaults describe an APPROVED policy for
 * `fake-source.test` that allows /jobs/* and forbids /api/, reviewed until 2027-03-11.
 */
final class PolicyFixtures
{
    /**
     * @param  list<string>  $allowedHosts
     * @param  list<AllowedPath>|null  $allowedPaths  Null means the default /jobs/* entry.
     * @param  list<string>  $forbiddenPaths
     */
    public static function terms(
        SourcePolicyStatus $status = SourcePolicyStatus::Approved,
        bool $automatedAccess = true,
        array $allowedHosts = ['fake-source.test'],
        ?array $allowedPaths = null,
        array $forbiddenPaths = ['/api/'],
        ?DateTimeImmutable $nextReviewAt = new DateTimeImmutable('2027-03-11T00:00:00Z'),
        int $requestsPerMinute = 2,
        int $maxConcurrency = 1,
        ?string $decisionNotes = null,
        ?PollingWindow $pollingWindow = null,
    ): SourcePolicyTerms {
        return new SourcePolicyTerms(
            status: $status,
            acquisitionMethod: 'sitemap_discovery',
            permissions: new SourcePermissions(
                automatedAccess: $automatedAccess,
                metadata: ['title' => MetadataPermission::Allowed, 'salary' => MetadataPermission::PendingReview],
            ),
            allowedHosts: $allowedHosts,
            allowedPaths: $allowedPaths ?? [new AllowedPath('fake-source.test', '/jobs/*')],
            forbiddenPaths: $forbiddenPaths,
            robotsSignals: [],
            requestsPerMinute: $requestsPerMinute,
            maxConcurrency: $maxConcurrency,
            rawBodyRetentionDays: 0,
            normalizedHistoryRetentionDays: 730,
            linkBackRequired: true,
            showSourceName: true,
            robotsReviewedAt: new DateTimeImmutable('2026-12-11T00:00:00Z'),
            termsReviewedAt: null,
            nextReviewAt: $nextReviewAt,
            decisionNotes: $decisionNotes,
            pollingWindow: $pollingWindow,
        );
    }

    public static function policy(
        ?SourcePolicyTerms $terms = null,
        bool $enabled = true,
        string $sourceCode = 'test_source',
        int $version = 1,
    ): SourcePolicy {
        return new SourcePolicy(
            policyId: '00000000-0000-7000-8000-000000000001',
            sourceCode: $sourceCode,
            sourceEnabled: $enabled,
            version: $version,
            effectiveFrom: new DateTimeImmutable('2026-12-11T00:00:00Z'),
            effectiveTo: null,
            terms: $terms ?? self::terms(),
        );
    }
}
