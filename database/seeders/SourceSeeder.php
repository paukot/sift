<?php

namespace Database\Seeders;

use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Models\Source;
use DateTimeImmutable;
use Illuminate\Database\Seeder;

/**
 * Seeds the five target boards, all disabled with a version 1 policy in
 * REVIEWING, plus the fake source in the local and testing environments.
 *
 * The values mirror documentation/source-policies/*.yaml (Phase 0 drafts); the
 * YAML is not parsed at runtime. Every board policy denies automated access and
 * leaves every metadata field pending review, so the policy gate sends no
 * request for any real board until the owner reviews the terms and publishes a
 * new version.
 *
 * Safe to run repeatedly: an unchanged policy creates no new version, and the
 * enabled flag of an existing source is never touched. Outside local and
 * testing, an existing policy is never replaced, so a reviewed policy cannot be
 * reset to its draft by re-seeding.
 */
class SourceSeeder extends Seeder
{
    private const EFFECTIVE_FROM = '2026-12-11T00:00:00Z';

    private const NEXT_REVIEW_AT = '2027-03-11T00:00:00Z';

    private const METADATA_FIELDS = ['url', 'title', 'employer', 'location', 'salary', 'technologies', 'published_at'];

    public function run(GetEffectivePolicy $effectivePolicy, PublishSourcePolicyVersion $publish): void
    {
        $mayReplaceExistingPolicies = app()->environment(['local', 'testing']);

        foreach ($this->sources() as $code => $definition) {
            $source = Source::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $definition['name'],
                    'base_url' => $definition['base_url'],
                    'enabled' => $definition['enabled'],
                    'health_status' => 'unknown',
                    'policy_status' => SourcePolicyStatus::Unreviewed,
                ],
            );

            $source->fill(['name' => $definition['name'], 'base_url' => $definition['base_url']])->save();

            $existing = $effectivePolicy($code);

            if ($existing === null) {
                $publish($code, $definition['terms'], new DateTimeImmutable(self::EFFECTIVE_FROM));
            } elseif ($mayReplaceExistingPolicies) {
                $publish($code, $definition['terms']);
            }
        }
    }

    /**
     * @return array<string, array{name: string, base_url: string, enabled: bool, terms: SourcePolicyTerms}>
     */
    private function sources(): array
    {
        $sources = $this->boards();

        if (app()->environment(['local', 'testing'])) {
            $sources['fake_source'] = [
                'name' => 'Fake Source',
                'base_url' => 'https://fake-source.test',
                'enabled' => true,
                'terms' => $this->fakeSourceTerms(),
            ];
        }

        return $sources;
    }

    /**
     * @return array<string, array{name: string, base_url: string, enabled: bool, terms: SourcePolicyTerms}>
     */
    private function boards(): array
    {
        return [
            'no_fluff_jobs' => $this->board(
                code: 'no_fluff_jobs',
                name: 'No Fluff Jobs',
                baseUrl: 'https://nofluffjobs.com',
                acquisitionMethod: 'manual_url_capture',
                allowedHosts: ['nofluffjobs.com'],
                allowedPaths: [],
                forbiddenPaths: [
                    '/pdf/', '/not-found*', '*/job/job/*', '/api/', '/posting/', '/pl/posting/', '/hu/posting/',
                    '/ua/posting/', '/cz/posting/', '/sk/posting/', '/nl/posting/', '/ua-ru/posting/', '/signal',
                ],
                robotsSignals: [],
            ),
            'just_join_it' => $this->board(
                code: 'just_join_it',
                name: 'Just Join IT',
                baseUrl: 'https://justjoin.it',
                acquisitionMethod: 'sitemap_discovery',
                allowedHosts: ['justjoin.it', 'public.justjoin.com'],
                allowedPaths: [
                    new AllowedPath('justjoin.it', '/sitemaps/active-jobs.xml'),
                    new AllowedPath('public.justjoin.com', '/justjoinit/sitemaps/*'),
                ],
                forbiddenPaths: [
                    '/oferty-pracy/*,*', '/api/', '/profile', '/shared-gfx/', '/_styles', '/_scripts', '/_images',
                    '/_images-app', '/templates', '/_includes', '/_files', '/terms-and-privacy-policies', '/pdf/',
                    '/devs', '/admin/',
                ],
                robotsSignals: [],
            ),
            'the_protocol' => $this->board(
                code: 'the_protocol',
                name: 'the:protocol',
                baseUrl: 'https://theprotocol.it',
                acquisitionMethod: 'sitemap_discovery',
                allowedHosts: ['theprotocol.it'],
                allowedPaths: [
                    new AllowedPath('theprotocol.it', '/sitemap_index.xml'),
                    new AllowedPath('theprotocol.it', '/sitemaps/CurrentOffers/*'),
                ],
                forbiddenPaths: ['/_next/'],
                robotsSignals: [
                    'content_signal' => ['search' => 'yes', 'ai_train' => 'no', 'use' => 'reference'],
                    'ai_input' => 'not_published',
                    'named_ai_crawlers_disallowed' => true,
                    'rights_reservation' => 'EU Directive 2019/790 Article 4',
                ],
            ),
            'bulldogjob' => $this->board(
                code: 'bulldogjob',
                name: 'Bulldogjob',
                baseUrl: 'https://bulldogjob.pl',
                acquisitionMethod: 'sitemap_discovery',
                allowedHosts: ['bulldogjob.pl'],
                allowedPaths: [new AllowedPath('bulldogjob.pl', '/sitemap.xml.gz')],
                forbiddenPaths: [
                    '/Pzit*', '/auth', '/page', '/feeds', '/authors', '/withSalary,true', '/salaryBrackets',
                    '/account', '/faq', '/files', '/index',
                ],
                robotsSignals: [],
            ),
            'pracuj_pl' => $this->board(
                code: 'pracuj_pl',
                name: 'Pracuj.pl',
                baseUrl: 'https://www.pracuj.pl',
                acquisitionMethod: 'sitemap_discovery',
                allowedHosts: ['www.pracuj.pl'],
                allowedPaths: [new AllowedPath('www.pracuj.pl', '/SiteMaps/CurrentOffers/*')],
                forbiddenPaths: [
                    '/_styles/', '/_scripts/', '/_images/', '/_images-app/', '/templates/', '/_includes/', '/_files/',
                    '/L/', '/l/', '/konto/', '/mpimages/', '/oferty-loga-firm/', '/kompendium-hr/', '/e-pracodawcy/',
                    '/e-praktyki/',
                ],
                robotsSignals: [
                    'content_signal' => ['search' => 'yes', 'ai_train' => 'no', 'use' => 'reference'],
                    'ai_input' => 'not_published',
                    'named_ai_crawlers_disallowed' => true,
                ],
            ),
        ];
    }

    /**
     * A board still under review: no automated access, nothing approved, a
     * conservative 2 requests per minute with one connection, and raw bodies
     * not kept.
     *
     * @param  list<string>  $allowedHosts
     * @param  list<AllowedPath>  $allowedPaths
     * @param  list<string>  $forbiddenPaths
     * @param  array<string, mixed>  $robotsSignals
     * @return array{name: string, base_url: string, enabled: bool, terms: SourcePolicyTerms}
     */
    private function board(
        string $code,
        string $name,
        string $baseUrl,
        string $acquisitionMethod,
        array $allowedHosts,
        array $allowedPaths,
        array $forbiddenPaths,
        array $robotsSignals,
    ): array {
        return [
            'name' => $name,
            'base_url' => $baseUrl,
            'enabled' => false,
            'terms' => new SourcePolicyTerms(
                status: SourcePolicyStatus::Reviewing,
                acquisitionMethod: $acquisitionMethod,
                permissions: new SourcePermissions(
                    metadata: array_fill_keys(self::METADATA_FIELDS, MetadataPermission::PendingReview),
                ),
                allowedHosts: $allowedHosts,
                allowedPaths: $allowedPaths,
                forbiddenPaths: $forbiddenPaths,
                robotsSignals: $robotsSignals,
                requestsPerMinute: 2,
                maxConcurrency: 1,
                rawBodyRetentionDays: 0,
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: null,
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: null,
                decisionNotes: 'Phase 0 research draft, see documentation/source-policies/'.$code.'.yaml. Evidence: robots.txt only, read 2026-12-11. Terms not reviewed by the owner.',
            ),
        ];
    }

    /**
     * The fake source accepts requests to `fake-source.test` only, which is
     * never resolved over the network: its adapter serves in-memory fixtures.
     */
    private function fakeSourceTerms(): SourcePolicyTerms
    {
        return new SourcePolicyTerms(
            status: SourcePolicyStatus::Approved,
            acquisitionMethod: 'fixture',
            permissions: new SourcePermissions(
                automatedAccess: true,
                metadata: array_fill_keys(self::METADATA_FIELDS, MetadataPermission::Allowed),
            ),
            allowedHosts: ['fake-source.test'],
            allowedPaths: [
                new AllowedPath('fake-source.test', '/jobs/*'),
                new AllowedPath('fake-source.test', '/sitemap.xml'),
            ],
            forbiddenPaths: ['/api/', '/admin/'],
            robotsSignals: [],
            requestsPerMinute: 60,
            maxConcurrency: 1,
            rawBodyRetentionDays: 0,
            normalizedHistoryRetentionDays: 730,
            linkBackRequired: false,
            showSourceName: true,
            robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
            termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
            nextReviewAt: new DateTimeImmutable('2099-01-01T00:00:00Z'),
            reviewer: 'seeder',
            decisionNotes: 'Fixture source for tests and local development. It has no real host.',
        );
    }
}
