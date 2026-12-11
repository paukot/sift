<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\PathPattern;
use App\Modules\Sources\Domain\RequestTarget;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PolicyFixtures;

class PathRulesTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function forbiddenPatterns(): array
    {
        return [
            'directory prefix' => ['/api/', '/api/jobs', true],
            'prefix is not a substring' => ['/api/', '/public/api/jobs', false],
            'prefix without trailing slash' => ['/signal', '/signal-boost', true],
            'wildcard suffix' => ['/not-found*', '/not-found/abc', true],
            'leading wildcard' => ['*/job/job/*', '/pl/job/job/123', true],
            'wildcard crosses slashes' => ['/oferty-pracy/*,*', '/oferty-pracy/a/b,c', true],
            'end anchor matches' => ['/exact$', '/exact', true],
            'end anchor rejects longer' => ['/exact$', '/exact/more', false],
            'case insensitive' => ['/L/', '/l/anything', true],
            'query is part of the target' => ['/jobs?secret=', '/jobs?secret=1', true],
            'regex characters are literal' => ['/a.b/', '/aXb/', false],
        ];
    }

    #[DataProvider('forbiddenPatterns')]
    public function test_forbidden_patterns_follow_robots_semantics(string $pattern, string $target, bool $expected): void
    {
        $this->assertSame($expected, PathPattern::forbidden($pattern)->matches($target));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function allowedPatterns(): array
    {
        return [
            'wildcard tail' => ['/jobs/*', '/jobs/123', true],
            'must match whole path' => ['/sitemap.xml', '/sitemap.xml.bak', false],
            'dot is literal' => ['/sitemap.xml', '/sitemapXxml', false],
            'case sensitive' => ['/SiteMaps/*', '/sitemaps/a.xml', false],
            'middle wildcard' => ['/sitemaps/active-jobs/*.xml', '/sitemaps/active-jobs/1.xml', true],
        ];
    }

    #[DataProvider('allowedPatterns')]
    public function test_allowed_patterns_must_match_the_whole_target(string $pattern, string $target, bool $expected): void
    {
        $this->assertSame($expected, PathPattern::allowed($pattern)->matches($target));
    }

    public function test_an_empty_pattern_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PathPattern::forbidden('');
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function requestTargets(): array
    {
        return [
            'plain' => ['https://a.test/jobs/1?x=1', ['/jobs/1?x=1']],
            'no path' => ['https://a.test', ['/']],
            'dot segments' => ['https://a.test/jobs/../api/x', ['/jobs/../api/x', '/api/x']],
            'encoded characters' => ['https://a.test/%61pi/x', ['/%61pi/x', '/api/x']],
            'double encoding' => ['https://a.test/%2561pi/x', ['/%2561pi/x', '/api/x']],
            'backslashes' => ['https://a.test/jobs\\..\\api/x', ['/jobs\\..\\api/x', '/api/x']],
            'trailing slash kept' => ['https://a.test/api/', ['/api/']],
        ];
    }

    /**
     * @param  list<string>  $expectedCandidates
     */
    #[DataProvider('requestTargets')]
    public function test_request_targets_expose_raw_and_normalised_paths(string $url, array $expectedCandidates): void
    {
        $target = RequestTarget::fromUrl($url);

        $this->assertNotNull($target);
        $this->assertSame($expectedCandidates, $target->candidates);
    }

    public function test_a_request_target_needs_an_absolute_http_url(): void
    {
        $this->assertNull(RequestTarget::fromUrl('file:///etc/passwd'));
        $this->assertNull(RequestTarget::fromUrl('/relative/path'));
        $this->assertNull(RequestTarget::fromUrl('ftp://a.test/x'));
    }

    public function test_a_forbidden_rule_cannot_be_bypassed_with_encoding_or_dot_segments(): void
    {
        $terms = PolicyFixtures::terms(allowedPaths: [new AllowedPath('fake-source.test', '/*')]);

        foreach (['/api/x', '/%61pi/x', '/jobs/../api/x', '/API/x'] as $path) {
            $target = RequestTarget::fromUrl('https://fake-source.test'.$path);

            $this->assertNotNull($target);
            $this->assertTrue($terms->forbidsPath($target), $path.' should be forbidden');
        }
    }

    public function test_an_allowlist_must_match_every_form_of_the_path(): void
    {
        $terms = PolicyFixtures::terms();

        $inside = RequestTarget::fromUrl('https://fake-source.test/jobs/12');
        $escaping = RequestTarget::fromUrl('https://fake-source.test/jobs/../admin');

        $this->assertNotNull($inside);
        $this->assertNotNull($escaping);
        $this->assertTrue($terms->allowsPath($inside));
        $this->assertFalse($terms->allowsPath($escaping));
    }

    public function test_review_expiry_fails_closed_without_a_next_review_date(): void
    {
        $now = new \DateTimeImmutable('2026-12-11T12:00:00Z');

        $this->assertFalse(PolicyFixtures::terms()->isReviewExpired($now));
        $this->assertTrue(PolicyFixtures::terms(nextReviewAt: null)->isReviewExpired($now));
        $this->assertTrue(PolicyFixtures::terms(nextReviewAt: $now)->isReviewExpired($now));
    }

    /**
     * @return array<string, array{SourcePolicyStatus, bool}>
     */
    public static function statuses(): array
    {
        return [
            'unreviewed' => [SourcePolicyStatus::Unreviewed, false],
            'reviewing' => [SourcePolicyStatus::Reviewing, false],
            'approved' => [SourcePolicyStatus::Approved, true],
            'restricted' => [SourcePolicyStatus::Restricted, true],
            'suspended' => [SourcePolicyStatus::Suspended, false],
            'revoked' => [SourcePolicyStatus::Revoked, false],
        ];
    }

    #[DataProvider('statuses')]
    public function test_only_approved_and_restricted_allow_network_access(SourcePolicyStatus $status, bool $expected): void
    {
        $this->assertSame($expected, $status->allowsNetworkAccess());
    }

    public function test_equal_terms_compare_equal_and_a_changed_value_does_not(): void
    {
        $this->assertTrue(PolicyFixtures::terms()->equals(PolicyFixtures::terms()));
        $this->assertFalse(PolicyFixtures::terms()->equals(PolicyFixtures::terms(requestsPerMinute: 3)));
        $this->assertFalse(PolicyFixtures::terms()->equals(PolicyFixtures::terms(decisionNotes: 'changed')));
    }
}
