<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\CommitListing;
use App\Modules\Ingestion\Application\Data\CommittedListing;
use App\Modules\Ingestion\Application\StartIngestionRun;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Listings\Application\ContentHasher;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SnapshotTerm;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\BuildEvaluationInput;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeListingFixtures;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use Database\Seeders\SourceSeeder;
use Database\Seeders\TaxonomySeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FrozenClock;
use Tests\TestCase;

/**
 * CommitListing maps a Sources candidate into the Listings module's own data
 * and records it. Each test works on the fake source with real taxonomy.
 */
class CommitListingTest extends TestCase
{
    use RefreshDatabase;

    private FrozenClock $clock;

    private SourceIdentity $source;

    private SourcePolicy $policy;

    private string $firstRunId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->seed(SourceSeeder::class);
        $this->seed(TaxonomySeeder::class);

        $this->source = $this->app->make(SourceRepository::class)->identityOf('fake_source') ?? $this->fail('The fake source is seeded.');
        $this->policy = $this->effectivePolicy();
        $this->firstRunId = $this->newRun('slot-0001-aaaa');
    }

    private function effectivePolicy(): SourcePolicy
    {
        return $this->app->make(GetEffectivePolicy::class)('fake_source') ?? $this->fail('The fake source has a policy.');
    }

    private function newRun(string $token): string
    {
        return $this->app->make(StartIngestionRun::class)(
            $this->source,
            $this->effectivePolicy(),
            RunSlot::manual($token),
            CorrelationId::fromString('3f2504e0-4f89-41d3-9a0c-0305e82c3301'),
        )->run->id;
    }

    /**
     * @return array{0: ListingCandidate, 1: AcquiredListing}
     */
    private function acquire(string $externalId = 'fake-001'): array
    {
        $adapter = new FakeSourceAdapter($this->clock);
        $acquired = $adapter->fetch(new ListingReference('fake_source', $externalId, FakeListingFixtures::urlFor($externalId)), $this->policy);
        $candidate = $adapter->normalize($acquired, new NormalizationContext('fake_source', 1, 'fake-1', new DateTimeImmutable('2026-12-11T12:00:00Z')));

        return [$candidate, $acquired];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function rebuilt(ListingCandidate $candidate, array $changes): ListingCandidate
    {
        return new ListingCandidate(...array_replace(get_object_vars($candidate), $changes));
    }

    private function commit(ListingCandidate $candidate, AcquiredListing $acquired, ?string $runId = null, ?SourcePolicy $policy = null): CommittedListing
    {
        return $this->app->make(CommitListing::class)($this->source, $policy ?? $this->policy, $runId ?? $this->firstRunId, $candidate, $acquired);
    }

    public function test_a_candidate_becomes_a_listing_with_canonical_facets_and_provenance(): void
    {
        [$candidate, $acquired] = $this->acquire();

        $committed = $this->commit($candidate, $acquired);

        $this->assertSame(ObservationOutcome::Created, $committed->outcome);
        $this->assertTrue($committed->snapshotCreated);
        $this->assertFalse($committed->replayed);

        $listing = SourceListing::query()->sole();
        $this->assertSame($committed->listingId, $listing->id);
        $this->assertSame($this->source->id, $listing->source_id);
        $this->assertSame('fake-001', $listing->external_id);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertSame('Senior Backend Developer (PHP)', $snapshot->title);
        $this->assertSame('hybrid', $snapshot->work_mode?->value);
        $this->assertSame(['hybrid'], $snapshot->work_modes);
        $this->assertNotNull($snapshot->role_term_id);
        $this->assertNotNull($snapshot->seniority_term_id);
        $this->assertNotNull($snapshot->employer_id);
        $this->assertSame('fake-1', $snapshot->adapter_version);
        $this->assertSame('fake-1', $snapshot->parser_version);
        $this->assertSame('core-4', $snapshot->dictionary_version);
        $this->assertSame('facets-2', $snapshot->normalizer_version);
        $this->assertSame($this->policy->version, $snapshot->policy_version);
        $this->assertSame('warszawa', $snapshot->locations[0]['city']);
        $this->assertSame('2026-12-08T09:00:00+00:00', $snapshot->published_at?->toIso8601String());
        $this->assertEquals(new DateTimeImmutable('2026-12-11T12:00:00Z'), new DateTimeImmutable((string) ($snapshot->source_attributes['_provenance']['acquired_at'] ?? '')));
        $this->assertSame(['hybrid'], $snapshot->source_attributes['work_mode_labels']);
        $this->assertGreaterThanOrEqual(3, SnapshotTerm::query()->where('snapshot_id', $snapshot->id)->count(), 'Role, seniority and technologies are linked as terms.');
    }

    public function test_skill_terms_keep_the_requirement_level_the_board_states(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $this->assertSame(['php', 'laravel', 'postgresql'], $candidate->technologies);

        $this->commit($this->rebuilt($candidate, ['technologyRequirements' => ['laravel' => 'required', 'postgresql' => 'optional', 'php' => 'optional']]), $acquired);

        $requirements = SnapshotTerm::query()
            ->join('taxonomy_terms', 'taxonomy_terms.id', '=', 'snapshot_terms.term_id')
            ->where('snapshot_terms.relation', 'skill')
            ->orderBy('taxonomy_terms.code')
            ->toBase()
            ->pluck('snapshot_terms.requirement', 'taxonomy_terms.code')
            ->all();

        // PHP is nice-to-have on the board but named in the title, and the
        // strongest level wins: a title mention outranks optional.
        $this->assertSame(['laravel' => 'required', 'php' => 'mentioned', 'postgresql' => 'optional'], $requirements);
    }

    public function test_office_days_the_board_states_reach_the_snapshot_and_the_matcher(): void
    {
        [$candidate, $acquired] = $this->acquire();

        $this->commit($this->rebuilt($candidate, ['officeDaysPerWeek' => 2]), $acquired);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertSame(2, $snapshot->office_days_per_week);
        $this->assertSame('2 office days a week', $snapshot->office_frequency);

        $facts = app(SnapshotFactsReader::class)->find($snapshot->id);
        $this->assertNotNull($facts);
        $this->assertSame(2, app(BuildEvaluationInput::class)($facts)->officeDaysPerWeek);
    }

    public function test_a_salary_keeps_minor_units_and_resolves_its_contract(): void
    {
        [$candidate, $acquired] = $this->acquire();

        $this->commit($candidate, $acquired);

        $salary = SalaryRange::query()->sole();
        $this->assertSame(2_000_000, $salary->amount_min_minor);
        $this->assertSame(2_800_000, $salary->amount_max_minor);
        $this->assertSame('PLN', $salary->currency);
        $this->assertSame('month', $salary->period->value);
        $this->assertSame('gross', $salary->tax_basis->value);
        $this->assertTrue($salary->is_explicit);
        $this->assertNotNull($salary->contract_term_id, 'The label b2b maps to the canonical contract.');
    }

    public function test_a_contract_label_that_maps_to_nothing_is_kept_as_the_boards_label(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $candidate = $this->rebuilt($candidate, ['salaries' => [new SalaryOffer(1000, 2000, 'EUR', 'month', 'net', true, 'Honorarium xyz')]]);

        $this->commit($candidate, $acquired);

        $salary = SalaryRange::query()->sole();
        $this->assertNull($salary->contract_term_id);
        $this->assertSame('Honorarium xyz', $salary->contract_label);
        $this->assertSame('net', $salary->tax_basis->value);
    }

    public function test_the_same_content_in_another_run_is_an_observation_without_a_snapshot(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $this->commit($candidate, $acquired);

        $second = $this->commit($candidate, $acquired, $this->newRun('slot-0002-bbbb'));

        $this->assertSame(ObservationOutcome::Unchanged, $second->outcome);
        $this->assertFalse($second->snapshotCreated);
        $this->assertSame(1, ListingSnapshot::query()->count());
        $this->assertSame(2, ListingObservation::query()->count());
    }

    public function test_changed_content_creates_a_snapshot(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $this->commit($candidate, $acquired);

        $changed = $this->commit($this->rebuilt($candidate, ['title' => 'Lead Backend Developer (PHP)']), $acquired, $this->newRun('slot-0002-bbbb'));

        $this->assertSame(ObservationOutcome::Changed, $changed->outcome);
        $this->assertTrue($changed->snapshotCreated);
        $this->assertSame(2, ListingSnapshot::query()->count());
    }

    public function test_the_same_run_cannot_record_a_listing_twice(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $this->commit($candidate, $acquired);

        $replay = $this->commit($candidate, $acquired);

        $this->assertTrue($replay->replayed);
        $this->assertSame(1, ListingObservation::query()->count());
    }

    public function test_a_description_is_dropped_when_the_policy_forbids_storing_it_but_its_hash_stays(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $text = 'Build and run the billing platform.';
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $this->policy->terms->withPermissions(new SourcePermissions(
            automatedAccess: true,
            metadata: $this->policy->terms->permissions->metadata,
        )));
        $this->policy = $this->effectivePolicy();

        $this->commit($this->rebuilt($candidate, ['description' => $text]), $acquired, $this->newRun('slot-0002-bbbb'));

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertFalse($this->policy->terms->permissions->storeDescription);
        $this->assertNull($snapshot->description);
        $this->assertSame($this->app->make(ContentHasher::class)->descriptionHash($text), $snapshot->description_hash);
    }

    public function test_a_description_is_kept_when_the_policy_permits_storing_it(): void
    {
        $permissive = $this->policy->terms->withPermissions(new SourcePermissions(
            automatedAccess: true,
            storeDescription: true,
            metadata: $this->policy->terms->permissions->metadata,
        ));
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $permissive);
        $policy = $this->effectivePolicy();
        $this->assertTrue($policy->terms->permissions->storeDescription);
        [$candidate, $acquired] = $this->acquire();
        $text = 'Build and run the billing platform.';

        $this->commit($this->rebuilt($candidate, ['description' => $text]), $acquired, $this->newRun('slot-0002-bbbb'), $policy);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertSame($text, $snapshot->description);
        $this->assertSame($this->app->make(ContentHasher::class)->descriptionHash($text), $snapshot->description_hash);
        $this->assertSame($policy->version, $snapshot->policy_version);
    }

    public function test_a_detail_page_without_a_description_is_a_visible_gap_only_when_the_policy_would_keep_one(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $withoutText = $this->rebuilt($candidate, ['description' => null, 'descriptionHash' => null]);

        $this->app->make(CommitListing::class)($this->source, $this->policyStoringDescriptions(false), $this->firstRunId, $withoutText, $acquired, ObservationKind::Detail);
        $this->assertNotContains('description_missing', array_column(ListingSnapshot::query()->sole()->warnings, 'code'), 'A policy that keeps no description reports no gap.');

        $this->app->make(CommitListing::class)($this->source, $this->policyStoringDescriptions(true), $this->newRun('slot-0002-bbbb'), $this->rebuilt($withoutText, ['title' => 'Senior Backend Engineer (PHP)']), $acquired, ObservationKind::Detail);

        $warnings = ListingSnapshot::query()->latest('snapshot_number')->firstOrFail()->warnings;
        $this->assertContains(['code' => 'description_missing', 'field' => 'description', 'detail' => null], $warnings);
    }

    private function policyStoringDescriptions(bool $store): SourcePolicy
    {
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $this->policy->terms->withPermissions(new SourcePermissions(
            automatedAccess: true,
            storeDescription: $store,
            metadata: $this->policy->terms->permissions->metadata,
        )));
        $policy = $this->effectivePolicy();
        $this->assertSame($store, $policy->terms->permissions->storeDescription);

        return $policy;
    }

    public function test_warnings_keep_the_label_that_failed(): void
    {
        [$candidate, $acquired] = $this->acquire();

        $this->commit($this->rebuilt($candidate, ['seniorityLabels' => ['Wizard']]), $acquired);

        $this->assertContains(['code' => 'unmapped_label', 'field' => 'seniority', 'detail' => 'Wizard'], ListingSnapshot::query()->sole()->warnings);
    }

    public function test_a_hash_supplied_by_the_adapter_is_used_when_there_is_no_description(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $hash = hash('sha256', 'a description the adapter did not hand over');

        $this->commit($this->rebuilt($candidate, ['description' => null, 'descriptionHash' => $hash]), $acquired);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertNull($snapshot->description);
        $this->assertSame($hash, $snapshot->description_hash);
    }

    public function test_a_changed_description_hash_is_a_change_even_without_the_text(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $this->commit($this->rebuilt($candidate, ['description' => 'First text.']), $acquired);

        $second = $this->commit($this->rebuilt($candidate, ['description' => 'Second text.']), $acquired, $this->newRun('slot-0002-bbbb'));

        $this->assertSame(ObservationOutcome::Changed, $second->outcome);
    }

    public function test_the_raw_body_of_the_acquired_listing_is_never_stored(): void
    {
        [$candidate, $acquired] = $this->acquire();
        $withBody = new AcquiredListing($acquired->reference, $acquired->provenance, $acquired->data, '<html>secret page body</html>', 200);

        $this->commit($candidate, $withBody);

        $stored = json_encode([ListingSnapshot::query()->get()->toArray(), ListingObservation::query()->get()->toArray()], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret page body', $stored);
        $this->assertSame(200, ListingObservation::query()->sole()->http_status, 'Only the status of the exchange is kept.');
    }

    public function test_an_identity_conflict_reaches_the_caller_and_writes_nothing(): void
    {
        [$first, $acquired] = $this->acquire('fake-001');
        $this->commit($first, $acquired);
        [$second, $secondAcquired] = $this->acquire('fake-002');

        try {
            $this->commit($this->rebuilt($second, ['canonicalUrl' => $first->canonicalUrl]), $secondAcquired);
            $this->fail('The conflict must not be swallowed.');
        } catch (ListingIdentityConflict) {
            $this->assertSame(1, SourceListing::query()->count());
            $this->assertSame(1, ListingObservation::query()->count());
        }
    }

    public function test_a_language_label_is_stored_trimmed_and_lowercase_without_duplicates(): void
    {
        [$candidate, $acquired] = $this->acquire();

        $this->commit($this->rebuilt($candidate, ['languageLabels' => ['English ', 'english', 'Polish']]), $acquired);

        $this->assertSame(['english', 'polish'], ListingSnapshot::query()->sole()->languages);
    }
}
