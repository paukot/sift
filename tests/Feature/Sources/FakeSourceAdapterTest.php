<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\Failure\FailureCategory;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\NoAdapterRegistered;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class FakeSourceAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 12:00:00'));
    }

    private function adapter(): SourceAdapter
    {
        return $this->app->make(SourceAdapterRegistry::class)->adapterFor(FakeSourceAdapter::SOURCE_CODE);
    }

    private function context(): NormalizationContext
    {
        return new NormalizationContext('fake_source', 3, 'fake-parser-1', new DateTimeImmutable('2026-12-11T12:00:00Z'));
    }

    public function test_the_registry_serves_the_fake_adapter_only_for_its_source_code(): void
    {
        $registry = $this->app->make(SourceAdapterRegistry::class);

        $this->assertTrue($registry->has('fake_source'));
        $this->assertInstanceOf(FakeSourceAdapter::class, $registry->adapterFor('fake_source'));
        $this->assertFalse($registry->has('unknown_board'));

        $this->expectException(NoAdapterRegistered::class);

        $registry->adapterFor('unknown_board');
    }

    public function test_the_registry_has_no_fake_adapter_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';

        $this->assertFalse($this->app->make(SourceAdapterRegistry::class)->has('fake_source'));
    }

    public function test_capabilities_allow_at_most_one_discovery_page_and_no_raw_retention(): void
    {
        $capabilities = $this->adapter()->capabilities();

        $this->assertSame(1, $capabilities->maxDiscoveryPagesPerRun);
        $this->assertFalse($capabilities->supportsRawRetention);
        $this->assertTrue($capabilities->supportsDescriptionRetention);
        $this->assertTrue($capabilities->allowsAiProcessing);
        $this->assertFalse($capabilities->requiresDetailFetch, 'The fake source is an inline source.');
        $this->assertSame(0, $capabilities->maxFetchesPerRun);
        $this->assertSame(7, $capabilities->recheckAfterDays);
    }

    public function test_discover_fetch_and_normalize_produce_valid_candidates_without_any_http_request(): void
    {
        Http::fake();
        $adapter = $this->adapter();
        $policy = PolicyFixtures::policy(sourceCode: 'fake_source', version: 3);

        $page = $adapter->discover(DiscoveryCursor::initial(), $policy);

        $this->assertCount(3, $page->references);
        $this->assertTrue($page->isLast());

        $candidates = [];

        foreach ($page->references as $reference) {
            $acquired = $adapter->fetch($reference, $policy);
            $candidates[] = $adapter->normalize($acquired, $this->context());
        }

        $this->assertSame(['fake-001', 'fake-002', 'fake-003'], array_map(fn (ListingCandidate $candidate): string => $candidate->externalId, $candidates));
        Http::assertNothingSent();
    }

    public function test_a_normalized_candidate_carries_canonical_fields_and_provenance(): void
    {
        $adapter = $this->adapter();
        $policy = PolicyFixtures::policy(sourceCode: 'fake_source', version: 3);
        $reference = new ListingReference('fake_source', 'fake-001', 'https://fake-source.test/jobs/fake-001');

        $candidate = $adapter->normalize($adapter->fetch($reference, $policy), $this->context());

        $this->assertSame('Senior Backend Developer (PHP)', $candidate->title);
        $this->assertSame(['hybrid'], $candidate->workModeLabels);
        $this->assertSame(['Warsaw'], $candidate->locationTexts);
        $this->assertSame(['senior'], $candidate->seniorityLabels);
        $this->assertSame(['b2b'], $candidate->contractLabels);
        $this->assertCount(1, $candidate->salaries);
        $this->assertSame(2_000_000, $candidate->salaries[0]->minMinor);
        $this->assertSame(2_800_000, $candidate->salaries[0]->maxMinor);
        $this->assertSame('PLN', $candidate->salaries[0]->currency);
        $this->assertSame('month', $candidate->salaries[0]->period);
        $this->assertSame(['php', 'laravel', 'postgresql'], $candidate->technologies);
        $this->assertEquals(new DateTimeImmutable('2026-12-08T09:00:00Z'), $candidate->publishedAt);
        $this->assertStringStartsWith('We build billing software', (string) $candidate->description);

        $provenance = $candidate->provenance;
        $this->assertInstanceOf(AcquisitionProvenance::class, $provenance);
        $this->assertSame('fake_source', $provenance->sourceCode);
        $this->assertSame('fake-source.test', parse_url($provenance->canonicalUrl, PHP_URL_HOST));
        $this->assertSame(3, $provenance->policyVersion);
        $this->assertSame('fake-1', $provenance->adapterVersion);
        $this->assertSame(64, strlen($provenance->contentHash));
        $this->assertEquals(new DateTimeImmutable('2026-12-11T12:00:00Z'), $provenance->acquiredAt);
    }

    public function test_discovery_after_the_first_page_is_empty(): void
    {
        $policy = PolicyFixtures::policy(sourceCode: 'fake_source');

        $page = $this->adapter()->discover(DiscoveryCursor::initial()->advancedTo('page-2'), $policy);

        $this->assertSame([], $page->references);
        $this->assertTrue($page->isLast());
    }

    public function test_an_invalid_fixture_is_rejected_with_a_machine_readable_reason(): void
    {
        $adapter = $this->adapter();
        $policy = PolicyFixtures::policy(sourceCode: 'fake_source');
        $acquired = $adapter->fetch(new ListingReference('fake_source', 'fake-invalid', 'https://fake-source.test/jobs/fake-invalid'), $policy);

        try {
            $adapter->normalize($acquired, $this->context());
            $this->fail('The invalid listing should have been rejected.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame('title_missing', $failure->reasonCode);
            $this->assertSame(FailureCategory::InvalidDomainData, $failure->category());
            $this->assertFalse($failure->isRetryable());
        }
    }

    public function test_fetching_an_unknown_listing_fails(): void
    {
        $this->expectException(InvalidDomainData::class);

        $this->adapter()->fetch(
            new ListingReference('fake_source', 'does-not-exist', 'https://fake-source.test/jobs/does-not-exist'),
            PolicyFixtures::policy(sourceCode: 'fake_source'),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidCandidates(): array
    {
        return [
            'blank external id' => [['externalId' => ' '], 'external_id_missing'],
            'blank company' => [['companyName' => ''], 'company_missing'],
            'url without scheme' => [['canonicalUrl' => 'fake-source.test/jobs/1'], 'url_invalid'],
            'javascript url' => [['canonicalUrl' => 'javascript:alert(1)'], 'url_invalid'],
            'blank work mode label' => [['workModeLabels' => [' ']], 'work_mode_invalid'],
            'blank seniority label' => [['seniorityLabels' => ['']], 'seniority_invalid'],
            'blank contract label' => [['contractLabels' => ['b2b', ' ']], 'contract_invalid'],
            'blank location text' => [['locationTexts' => [' ']], 'location_invalid'],
            'blank language label' => [['languageLabels' => ['']], 'language_invalid'],
            'blank category label' => [['categoryLabel' => ' '], 'category_invalid'],
            'blank warning code' => [['warnings' => ['']], 'warning_invalid'],
            'salary without currency' => [['salaries' => [new SalaryOffer(100, null, '', 'month')]], 'salary_currency_invalid'],
            'salary with lowercase currency' => [['salaries' => [new SalaryOffer(100, null, 'pln', 'month')]], 'salary_currency_invalid'],
            'salary with an unknown period' => [['salaries' => [new SalaryOffer(100, null, 'PLN', 'fortnight')]], 'salary_period_invalid'],
            'salary with an unknown tax basis' => [['salaries' => [new SalaryOffer(100, null, 'PLN', 'month', 'brutto')]], 'salary_tax_basis_invalid'],
            'inverted salary range' => [['salaries' => [new SalaryOffer(300, 200, 'PLN', 'month')]], 'salary_range_invalid'],
            'negative salary' => [['salaries' => [new SalaryOffer(-1, null, 'PLN', 'month')]], 'salary_range_invalid'],
            'salary without an amount' => [['salaries' => [new SalaryOffer(null, null, 'PLN', 'month')]], 'salary_amount_missing'],
            'blank salary contract label' => [['salaries' => [new SalaryOffer(100, null, 'PLN', 'month', 'gross', true, ' ')]], 'contract_invalid'],
            'empty technology label' => [['technologies' => ['php', ' ']], 'technology_invalid'],
            'requirement for an unlisted technology' => [['technologies' => ['php'], 'technologyRequirements' => ['laravel' => 'required']], 'technology_requirement_invalid'],
            'unknown technology requirement' => [['technologies' => ['php'], 'technologyRequirements' => ['php' => 'must']], 'technology_requirement_invalid'],
            'office days below the week' => [['officeDaysPerWeek' => -1], 'office_days_invalid'],
            'office days beyond the week' => [['officeDaysPerWeek' => 6], 'office_days_invalid'],
            'expiry before publication' => [['publishedAt' => new DateTimeImmutable('2026-12-10'), 'expiresAt' => new DateTimeImmutable('2026-12-09')], 'dates_inverted'],
            'description hash that is not sha256' => [['descriptionHash' => 'ABC'], 'description_hash_invalid'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidCandidates')]
    public function test_a_candidate_with_invalid_data_cannot_be_constructed(array $overrides, string $reasonCode): void
    {
        $arguments = $overrides + [
            'sourceCode' => 'fake_source',
            'externalId' => 'fake-001',
            'canonicalUrl' => 'https://fake-source.test/jobs/fake-001',
            'title' => 'Developer',
            'companyName' => 'Acme',
            'provenance' => new AcquisitionProvenance('fake_source', 'https://fake-source.test/jobs/fake-001', new DateTimeImmutable('2026-12-11T12:00:00Z'), 1, 'fake-1', 'hash'),
        ];

        try {
            new ListingCandidate(...$arguments);
            $this->fail('The candidate should have been rejected.');
        } catch (InvalidDomainData $failure) {
            $this->assertSame($reasonCode, $failure->reasonCode);
        }
    }
}
