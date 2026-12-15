<?php

namespace App\Modules\Sources\Infrastructure\Policies;

use App\Modules\Sources\Application\Contracts\SourcePolicyCatalog;
use App\Modules\Sources\Application\Data\SourceDefinition;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use DateTimeImmutable;

/**
 * The policy definition of every source the application knows: the five target
 * boards, all disabled and under review, plus the fake source in the local and
 * testing environments. It is the single place these values live; the seeder
 * and `sources:publish-policy` both read it.
 *
 * The values mirror documentation/source-policies/*.yaml; the YAML is not
 * parsed at runtime and a parity test keeps the two equal. Every board denies
 * automated access and leaves every metadata field pending review until the
 * owner publishes a reviewed version. Every board may only be contacted during
 * working hours (Monday to Friday 08:00-18:00 Europe/Warsaw); the fake source
 * has no polling window.
 */
final readonly class BoardPolicyCatalog implements SourcePolicyCatalog
{
    private const EFFECTIVE_FROM = '2026-12-11T00:00:00Z';

    private const NEXT_REVIEW_AT = '2027-03-11T00:00:00Z';

    private const METADATA_FIELDS = ['url', 'title', 'employer', 'location', 'salary', 'technologies', 'published_at'];

    public function __construct(private bool $includeFakeSource) {}

    public function definitions(): array
    {
        $definitions = $this->boards();

        if ($this->includeFakeSource) {
            $definitions[] = new SourceDefinition(
                code: 'fake_source',
                name: 'Fake Source',
                baseUrl: 'https://fake-source.test',
                enabled: true,
                initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
                terms: $this->fakeSourceTerms(),
            );
        }

        return $definitions;
    }

    public function find(string $sourceCode): ?SourceDefinition
    {
        foreach ($this->definitions() as $definition) {
            if ($definition->code === $sourceCode) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * @return list<SourceDefinition>
     */
    private function boards(): array
    {
        return [
            $this->noFluffJobs(),
            $this->justJoinIt(),
            $this->theProtocol(),
            $this->bulldogjob(),
            $this->pracujPl(),
        ];
    }

    /**
     * Deferred policy for Pracuj.pl: owner reviewed terms and robots.txt,
     * keeping REVIEWING status, automated_access=false, and disabled=true
     * without an adapter until a metadata-only scope is confirmed.
     */
    private function pracujPl(): SourceDefinition
    {
        return new SourceDefinition(
            code: 'pracuj_pl',
            name: 'Pracuj.pl',
            baseUrl: 'https://www.pracuj.pl',
            enabled: false,
            initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
            terms: new SourcePolicyTerms(
                status: SourcePolicyStatus::Reviewing,
                acquisitionMethod: 'public_list_pages_deferred',
                permissions: new SourcePermissions(
                    automatedAccess: false,
                    metadata: array_fill_keys(self::METADATA_FIELDS, MetadataPermission::PendingReview),
                ),
                allowedHosts: ['www.pracuj.pl'],
                allowedPaths: [new AllowedPath('www.pracuj.pl', '/SiteMaps/CurrentOffers/*')],
                forbiddenPaths: [
                    '/_styles/', '/_scripts/', '/_images/', '/_images-app/', '/templates/', '/_includes/', '/_files/',
                    '/L/', '/l/', '/konto/', '/mpimages/', '/oferty-loga-firm/', '/kompendium-hr/', '/e-pracodawcy/',
                    '/e-praktyki/', '/aplikowanie/', '/aplikuj/',
                ],
                robotsSignals: [
                    'content_signal' => ['search' => 'yes', 'ai_train' => 'no', 'use' => 'reference'],
                    'ai_input' => 'not_published',
                    'named_ai_crawlers_disallowed' => true,
                    'rights_reservation' => 'EU Directive 2019/790 Article 4',
                ],
                requestsPerMinute: 2,
                maxConcurrency: 1,
                rawBodyRetentionDays: 0,
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: 'owner',
                decisionNotes: 'Owner attestation recorded 2026-12-11; status intentionally stays REVIEWING with automated_access=false and no adapter implemented. Research findings: public list page https://www.pracuj.pl/praca/php;kw answered HTTP 200 without a challenge through Cloudflare and embeds __NEXT_DATA__ with groupedOffers/offers; robots.txt publishes Content-Signal: search=yes, ai-train=no, use=reference with an EU Directive 2019/790 Article 4 reservation and an extensive named AI-crawler blocklist; offer sitemaps exist under /SiteMaps/CurrentOffers/SiteMapIndexJobOffers.xml; no official public API was found. Any Cloudflare challenge or HTTP 403 must stop the source immediately with no evasion. Adapter work stays deferred until the owner confirms a metadata-only scope.',
                pollingWindow: PollingWindow::workingHours(),
            ),
        );
    }

    /**
     * Approved restricted metadata policy for the:protocol (`use=reference`,
     * EU Directive 2019/790 Article 4 respected; owner attestation) reading
     * CurrentOffers sitemaps and light public offer pages while remaining
     * disabled until explicitly enabled by the owner.
     */
    private function theProtocol(): SourceDefinition
    {
        return new SourceDefinition(
            code: 'the_protocol',
            name: 'the:protocol',
            baseUrl: 'https://theprotocol.it',
            enabled: false,
            initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
            terms: new SourcePolicyTerms(
                status: SourcePolicyStatus::Restricted,
                acquisitionMethod: 'sitemap_then_public_page',
                permissions: new SourcePermissions(
                    automatedAccess: true,
                    metadata: array_fill_keys(self::METADATA_FIELDS, MetadataPermission::Allowed),
                ),
                allowedHosts: ['theprotocol.it', 'static.theprotocol.it'],
                allowedPaths: [
                    new AllowedPath('theprotocol.it', '/sitemap_index.xml'),
                    new AllowedPath('theprotocol.it', '/sitemaps/CurrentOffers/*'),
                    new AllowedPath('theprotocol.it', '/szczegoly/praca/*'),
                    new AllowedPath('static.theprotocol.it', '/sitemaps/CurrentOffers/*'),
                ],
                forbiddenPaths: ['/_next/'],
                robotsSignals: [
                    'content_signal' => ['search' => 'yes', 'ai_train' => 'no', 'use' => 'reference'],
                    'ai_input' => 'not_published',
                    'named_ai_crawlers_disallowed' => true,
                    'rights_reservation' => 'EU Directive 2019/790 Article 4',
                ],
                requestsPerMinute: 2,
                maxConcurrency: 1,
                rawBodyRetentionDays: 0,
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: 'owner',
                decisionNotes: 'Owner reviewed and accepted the terms for personal use (owner attestation). robots.txt declares Content-Signal: search=yes, ai-train=no, use=reference and reserves EU Directive 2019/790 Article 4 TDM rights, so raw bodies, description storage (store_description: false), and third-party AI (third_party_ai: false) remain strictly off. Sitemap discovery walks /sitemaps/CurrentOffers/sitemap_index.xml -> static.theprotocol.it sitemap parts (~5,900 offer URLs without lastmod), keyword-filtered by slug before light public offer-page fetches (/szczegoly/praca/*) at 2 rpm, concurrency 1 inside Mon-Fri 08:00-18:00 Europe/Warsaw.',
                pollingWindow: PollingWindow::workingHours(),
            ),
        );
    }

    /**
     * Approved restricted metadata policy for Bulldogjob, reading confirmed
     * public skill list pages inline from SSR `__NEXT_DATA__` (`pageProps.jobs`).
     */
    private function bulldogjob(): SourceDefinition
    {
        $metadata = array_fill_keys(self::METADATA_FIELDS, MetadataPermission::Allowed);
        $metadata['published_at'] = MetadataPermission::Denied;

        return new SourceDefinition(
            code: 'bulldogjob',
            name: 'Bulldogjob',
            baseUrl: 'https://bulldogjob.pl',
            enabled: false,
            initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
            terms: new SourcePolicyTerms(
                status: SourcePolicyStatus::Restricted,
                acquisitionMethod: 'public_list_pages',
                permissions: new SourcePermissions(
                    automatedAccess: true,
                    metadata: $metadata,
                ),
                allowedHosts: ['bulldogjob.pl'],
                allowedPaths: [
                    new AllowedPath('bulldogjob.pl', '/companies/jobs/s/skills,PHP'),
                    new AllowedPath('bulldogjob.pl', '/companies/jobs/s/skills,Laravel'),
                    new AllowedPath('bulldogjob.pl', '/companies/jobs/s/skills,TypeScript'),
                    new AllowedPath('bulldogjob.pl', '/companies/jobs/s/skills,Playwright'),
                    new AllowedPath('bulldogjob.pl', '/companies/jobs/s/skills,JavaScript'),
                ],
                forbiddenPaths: [
                    '/Pzit*', '/auth', '/page', '/feeds', '/authors', '/withSalary,true', '/salaryBrackets',
                    '/account', '/faq', '/files', '/index',
                ],
                robotsSignals: [],
                requestsPerMinute: 2,
                maxConcurrency: 1,
                rawBodyRetentionDays: 0,
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: 'owner',
                decisionNotes: 'Owner reviewed and accepted the terms for personal use (owner attestation; Regulamin returned HTTP 404 to tooling at Phase 0). No official API exists; /feeds, /api/, /account, and salary-filter routes (/withSalary,true, /salaryBrackets) are never used, and the gzip sitemap (/sitemap.xml.gz) is intentionally unused. Reads public skill list pages (/companies/jobs/s/skills,{Skill}) inline from embedded Next.js SSR pageProps.jobs state (ignoring __APOLLO_STATE__); no detail-page fetches, published_at stays denied, and raw bodies, descriptions, and third-party AI stay off.',
                pollingWindow: PollingWindow::workingHours(),
            ),
        );
    }

    /**
     * Approved restricted metadata policy for No Fluff Jobs, reading public
     * list pages inline (no detail-page fetches, no transfer-state JSON, no /api/).
     */
    private function noFluffJobs(): SourceDefinition
    {
        $metadata = array_fill_keys(self::METADATA_FIELDS, MetadataPermission::Allowed);
        $metadata['published_at'] = MetadataPermission::Denied;

        return new SourceDefinition(
            code: 'no_fluff_jobs',
            name: 'No Fluff Jobs',
            baseUrl: 'https://nofluffjobs.com',
            enabled: false,
            initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
            terms: new SourcePolicyTerms(
                status: SourcePolicyStatus::Restricted,
                acquisitionMethod: 'public_list_pages',
                permissions: new SourcePermissions(
                    automatedAccess: true,
                    metadata: $metadata,
                ),
                allowedHosts: ['nofluffjobs.com'],
                allowedPaths: [
                    new AllowedPath('nofluffjobs.com', '/pl/php'),
                    new AllowedPath('nofluffjobs.com', '/pl/php?page=*'),
                    new AllowedPath('nofluffjobs.com', '/pl/laravel'),
                    new AllowedPath('nofluffjobs.com', '/pl/laravel?page=*'),
                    new AllowedPath('nofluffjobs.com', '/pl/typescript'),
                    new AllowedPath('nofluffjobs.com', '/pl/typescript?page=*'),
                    new AllowedPath('nofluffjobs.com', '/pl/playwright'),
                    new AllowedPath('nofluffjobs.com', '/pl/playwright?page=*'),
                    new AllowedPath('nofluffjobs.com', '/pl/testing'),
                    new AllowedPath('nofluffjobs.com', '/pl/testing?page=*'),
                    new AllowedPath('nofluffjobs.com', '/pl/javascript'),
                    new AllowedPath('nofluffjobs.com', '/pl/javascript?page=*'),
                ],
                forbiddenPaths: [
                    '/pdf/', '/not-found*', '*/job/job/*', '/api/', '/posting/', '/pl/posting/', '/hu/posting/',
                    '/ua/posting/', '/cz/posting/', '/sk/posting/', '/nl/posting/', '/ua-ru/posting/', '/signal',
                ],
                robotsSignals: [],
                requestsPerMinute: 2,
                maxConcurrency: 1,
                rawBodyRetentionDays: 0,
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: 'owner',
                decisionNotes: 'Owner reviewed and accepted the terms for personal use (owner attestation). No sitemap or official public API exists; /api/ and /posting/ are disallowed in robots.txt and never used. Server-rendered public list pages for confirmed slugs (/pl/php, /pl/laravel, /pl/typescript, /pl/playwright, /pl/testing, /pl/javascript with ?page=*) carry inline result cards (excluding recommendations and ignoring embedded serverApp-state JSON), so /pl/job/* detail pages are intentionally not allowlisted and published_at stays disabled. Raw bodies, descriptions, and third-party AI stay off.',
                pollingWindow: PollingWindow::workingHours(),
            ),
        );
    }

    /**
     * Approved restricted metadata policy for Just Join IT, backed by the
     * owner's terms review while staying disabled until the owner turns it on.
     */
    private function justJoinIt(): SourceDefinition
    {
        return new SourceDefinition(
            code: 'just_join_it',
            name: 'Just Join IT',
            baseUrl: 'https://justjoin.it',
            enabled: false,
            initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
            terms: new SourcePolicyTerms(
                status: SourcePolicyStatus::Restricted,
                acquisitionMethod: 'sitemap_then_public_page',
                permissions: new SourcePermissions(
                    automatedAccess: true,
                    metadata: array_fill_keys(self::METADATA_FIELDS, MetadataPermission::Allowed),
                ),
                allowedHosts: ['justjoin.it', 'public.justjoin.com'],
                allowedPaths: [
                    new AllowedPath('justjoin.it', '/sitemaps/active-jobs.xml'),
                    new AllowedPath('justjoin.it', '/sitemaps/active-jobs/*'),
                    new AllowedPath('justjoin.it', '/job-offer/*'),
                    new AllowedPath('public.justjoin.com', '/justjoinit/sitemaps/*'),
                ],
                forbiddenPaths: [
                    '/oferty-pracy/*,*', '/api/', '/profile', '/shared-gfx/', '/_styles', '/_scripts', '/_images',
                    '/_images-app', '/templates', '/_includes', '/_files', '/terms-and-privacy-policies', '/pdf/',
                    '/devs', '/admin/',
                ],
                robotsSignals: [],
                requestsPerMinute: 2,
                maxConcurrency: 1,
                rawBodyRetentionDays: 0,
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: 'owner',
                decisionNotes: 'Owner reviewed and accepted the terms for personal use (owner attestation; /terms-and-privacy-policies is robots-disallowed and was not read by tooling). No official public API found; /api/ is never used. Sitemap discovery (/sitemaps/active-jobs.xml -> parts) yields URL, lastmod, and slug hints only, so public offer pages (/job-offer/*) are fetched lightly inside Mon-Fri 08:00-18:00 Europe/Warsaw at 2 rpm, concurrency 1, for new and stale in-scope offers only. Descriptions, raw bodies, and third-party AI stay disabled.',
                pollingWindow: PollingWindow::workingHours(),
            ),
        );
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
