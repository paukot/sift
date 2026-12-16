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
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * The policy definition of every source the application knows: the five target
 * boards (all seeded disabled), plus the fake source in the local and testing
 * environments. It is the single place these values live; the seeder,
 * `sources:publish-policy` and the settings page all publish from it.
 *
 * Sift is for the owner's personal use (ADR 0011), so a board's policy no
 * longer narrows what is collected: every board is APPROVED, every path of its
 * hosts is allowed except login, account and apply pages, and every permission
 * is granted. What stays are the limits that keep a board from being hammered,
 * all set by the owner in Settings: the request rate and concurrency, the
 * collection window (one for all boards, or a board's own, or none at all) and
 * how long fetched pages are kept for debugging. The kill switch, the circuit
 * breaker and the challenge detector work as before.
 *
 * The values mirror documentation/source-policies/*.yaml at the default
 * settings; the YAML is not parsed at runtime and a parity test keeps the two
 * equal. The fake source has no polling window.
 */
final readonly class BoardPolicyCatalog implements SourcePolicyCatalog
{
    private const EFFECTIVE_FROM = '2026-12-11T00:00:00Z';

    /** Reviews are no longer a gate (ADR 0011); the date only keeps the gate's expiry check from firing. */
    private const NEXT_REVIEW_AT = '2099-12-31T00:00:00Z';

    private const METADATA_FIELDS = ['url', 'title', 'employer', 'location', 'salary', 'technologies', 'published_at'];

    /**
     * Pages tied to a login: Sift never signs in, applies or touches an account.
     * Robots-style prefixes, so they also cover what lies below them; the apply
     * patterns start with `*` because boards put them under each job's address.
     */
    private const ACCOUNT_PATHS = [
        '/login', '/logowanie', '/register', '/rejestracja', '/auth', '/account', '/konto', '/profile',
        '*/apply', '*/aplikuj', '*/aplikowanie',
    ];

    private const DEFAULT_REQUESTS_PER_MINUTE = 6;

    private const MAX_REQUESTS_PER_MINUTE = 30;

    private const MAX_CONCURRENCY = 5;

    private const DEFAULT_RAW_BODY_RETENTION_DAYS = 7;

    private const MAX_RAW_BODY_RETENTION_DAYS = 90;

    private const DECISION_NOTES = 'Owner decision 2026-12-16 (ADR 0011): Sift is for personal use, so the board is approved without a path allowlist or field restrictions. Every page of its hosts may be read except login, account and apply pages. Rate, concurrency, collection window and raw-page retention come from Settings. A challenge, CAPTCHA, login wall or HTTP 403 still stops the source; nothing evades it.';

    public function __construct(
        private bool $includeFakeSource,
        private ?Repository $config = null,
    ) {}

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
            $this->board('no_fluff_jobs', 'No Fluff Jobs', 'https://nofluffjobs.com', 'public_list_pages', ['nofluffjobs.com']),
            $this->board('just_join_it', 'Just Join IT', 'https://justjoin.it', 'sitemap_then_public_page', ['justjoin.it', 'public.justjoin.com'], ['/devs', '/admin']),
            $this->board('the_protocol', 'the:protocol', 'https://theprotocol.it', 'sitemap_then_public_page', ['theprotocol.it', 'static.theprotocol.it'], [], [
                'content_signal' => ['search' => 'yes', 'ai_train' => 'no', 'use' => 'reference'],
                'ai_input' => 'not_published',
                'named_ai_crawlers_disallowed' => true,
                'rights_reservation' => 'EU Directive 2019/790 Article 4',
            ]),
            $this->board('bulldogjob', 'Bulldogjob', 'https://bulldogjob.pl', 'public_list_pages', ['bulldogjob.pl']),
            $this->board('pracuj_pl', 'Pracuj.pl', 'https://www.pracuj.pl', 'public_list_pages', ['www.pracuj.pl'], ['/e-pracodawcy/'], [
                'content_signal' => ['search' => 'yes', 'ai_train' => 'no', 'use' => 'reference'],
                'ai_input' => 'not_published',
                'named_ai_crawlers_disallowed' => true,
                'rights_reservation' => 'EU Directive 2019/790 Article 4',
            ]),
        ];
    }

    /**
     * One board under the owner-controlled terms. Robots signals are kept as
     * the evidence recorded at review; they are informational and gate nothing.
     *
     * @param  list<string>  $hosts
     * @param  list<string>  $extraForbiddenPaths  Login or account areas only this board has.
     * @param  array<string, mixed>  $robotsSignals
     */
    private function board(string $code, string $name, string $baseUrl, string $acquisitionMethod, array $hosts, array $extraForbiddenPaths = [], array $robotsSignals = []): SourceDefinition
    {
        return new SourceDefinition(
            code: $code,
            name: $name,
            baseUrl: $baseUrl,
            enabled: false,
            initialEffectiveFrom: new DateTimeImmutable(self::EFFECTIVE_FROM),
            terms: new SourcePolicyTerms(
                status: SourcePolicyStatus::Approved,
                acquisitionMethod: $acquisitionMethod,
                permissions: new SourcePermissions(
                    automatedAccess: true,
                    storeRawBody: true,
                    storeDescription: true,
                    displayDescriptionLocally: true,
                    thirdPartyAi: true,
                    metadata: array_fill_keys(self::METADATA_FIELDS, MetadataPermission::Allowed),
                ),
                allowedHosts: $hosts,
                allowedPaths: array_map(static fn (string $host): AllowedPath => new AllowedPath($host, '/*'), $hosts),
                forbiddenPaths: [...self::ACCOUNT_PATHS, ...$extraForbiddenPaths],
                robotsSignals: $robotsSignals,
                requestsPerMinute: $this->integer("sift.sources.{$code}.requests_per_minute", self::DEFAULT_REQUESTS_PER_MINUTE, 1, self::MAX_REQUESTS_PER_MINUTE),
                maxConcurrency: $this->integer("sift.sources.{$code}.max_concurrency", 1, 1, self::MAX_CONCURRENCY),
                rawBodyRetentionDays: $this->integer('sift.collection.raw_body_retention_days', self::DEFAULT_RAW_BODY_RETENTION_DAYS, 0, self::MAX_RAW_BODY_RETENTION_DAYS),
                normalizedHistoryRetentionDays: 730,
                linkBackRequired: true,
                showSourceName: true,
                robotsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                termsReviewedAt: new DateTimeImmutable(self::EFFECTIVE_FROM),
                nextReviewAt: new DateTimeImmutable(self::NEXT_REVIEW_AT),
                reviewer: 'owner',
                decisionNotes: self::DECISION_NOTES,
                pollingWindow: $this->pollingWindow($code),
            ),
        );
    }

    /**
     * The board's own window when it has one turned on, otherwise the window
     * for all boards; null when the one that applies is "any time". A value
     * that cannot form a window (only possible through a hand-edited
     * environment, as Settings validates) falls back to working hours.
     */
    private function pollingWindow(string $code): ?PollingWindow
    {
        $own = $this->config?->get("sift.sources.{$code}.window");
        $window = is_array($own) && ($own['own'] ?? false) === true ? $own : $this->config?->get('sift.collection.window');

        if (! is_array($window)) {
            return PollingWindow::workingHours();
        }

        if (($window['any_time'] ?? false) === true) {
            return null;
        }

        try {
            return PollingWindow::fromArray([
                'timezone' => $window['timezone'] ?? null,
                'days' => $window['days'] ?? null,
                'start' => $window['start'] ?? null,
                'end' => $window['end'] ?? null,
            ]);
        } catch (InvalidArgumentException) {
            return PollingWindow::workingHours();
        }
    }

    private function integer(string $key, int $default, int $min, int $max): int
    {
        $value = $this->config?->get($key);

        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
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
                storeDescription: true,
                displayDescriptionLocally: true,
                thirdPartyAi: true,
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
