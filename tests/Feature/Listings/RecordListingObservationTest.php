<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Application\Data\ContentProvenance;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\ChangeField;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingDiscovered;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Listings\Domain\ListingLifecycleChanged;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Listings\Domain\ObservationResult;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\EmployerAlias;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SnapshotTerm;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use Database\Seeders\TaxonomySeeder;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\ListingFixtures;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class RecordListingObservationTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpListings();
        $this->seed(TaxonomySeeder::class);
    }

    public function test_the_first_record_creates_the_listing_snapshot_one_and_an_observation(): void
    {
        $run = $this->newRun();

        $recorded = $this->record($run);

        $this->assertSame(ObservationOutcome::Created, $recorded->outcome);
        $this->assertTrue($recorded->snapshotCreated);
        $this->assertFalse($recorded->reactivated);
        $this->assertFalse($recorded->replayed);

        $listing = SourceListing::query()->sole();
        $this->assertSame($recorded->listingId, $listing->id);
        $this->assertSame($this->source->id, $listing->source_id);
        $this->assertSame('offer-1', $listing->external_id);
        $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status);
        $this->assertSame($recorded->snapshotId, $listing->current_snapshot_id);
        $this->assertSame(0, $listing->missing_run_count);
        $this->assertEquals($this->clock->now(), $listing->first_seen_at);
        $this->assertEquals($this->clock->now(), $listing->last_seen_at);
        $this->assertEquals($this->clock->now(), $listing->last_checked_at);
        $this->assertNull($listing->last_detail_fetched_at);
        $this->assertNotNull($listing->employer_id);
        $this->assertEquals(new DateTimeImmutable('2026-12-10 08:00:00+00:00'), $listing->published_at);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertSame(1, $snapshot->snapshot_number);
        $this->assertNull($snapshot->valid_to);
        $this->assertEquals($this->clock->now(), $snapshot->valid_from);
        $this->assertSame('Senior PHP Developer', $snapshot->title);
        $this->assertSame('senior php developer', $snapshot->normalized_title);
        $this->assertSame('content-3', $snapshot->hash_version);
        $this->assertSame('adapter-1', $snapshot->adapter_version);
        $this->assertSame('parser-1', $snapshot->parser_version);
        $this->assertSame('facets-1', $snapshot->normalizer_version);
        $this->assertSame('core-1', $snapshot->dictionary_version);
        $this->assertSame(1, $snapshot->policy_version);
        $this->assertSame(ListingWorkMode::Hybrid, $snapshot->work_mode);
        $this->assertSame($listing->employer_id, $snapshot->employer_id);
        $this->assertNotNull($snapshot->role_term_id);
        $this->assertNotNull($snapshot->seniority_term_id);
        $this->assertSame([], ListingChangeEvent::query()->get()->all());

        $observation = ListingObservation::query()->sole();
        $this->assertSame($listing->id, $observation->source_listing_id);
        $this->assertSame($run->id, $observation->ingestion_run_id);
        $this->assertSame(ObservationKind::Discovery, $observation->kind);
        $this->assertSame(ObservationResult::Present, $observation->result);
        $this->assertSame($snapshot->content_hash, $observation->content_hash);
        $this->assertSame($snapshot->id, $observation->snapshot_id);

        $status = SourceStatusEvent::query()->sole();
        $this->assertNull($status->from_status);
        $this->assertSame(LifecycleStatus::Active, $status->to_status);
        $this->assertSame('discovered', $status->reason_code);
    }

    public function test_the_snapshot_keeps_the_payload_that_was_hashed_and_its_term_links(): void
    {
        $this->record($this->newRun());

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertSame('Senior PHP Developer', $snapshot->canonical_content['title']);
        $this->assertSame(['laravel', 'php'], array_column($snapshot->canonical_content['technologies'], 'code'));

        $terms = SnapshotTerm::query()->where('snapshot_id', $snapshot->id)->get();
        $this->assertEqualsCanonicalizing(
            [TermRelation::Role, TermRelation::Seniority, TermRelation::Contract, TermRelation::Skill, TermRelation::Skill, TermRelation::Location],
            $terms->map(fn (SnapshotTerm $term): TermRelation => $term->relation)->all(),
        );

        $php = TaxonomyTermRecord::query()->where('type', TaxonomyType::Technology->value)->where('code', 'php')->firstOrFail();
        $phpLink = $terms->firstWhere('term_id', $php->id);
        $this->assertNotNull($phpLink);
        $this->assertSame(95, $phpLink->confidence);
        $this->assertSame('PHP', $phpLink->evidence['raw']);

        $this->assertEquals([['kind' => 'city', 'raw' => 'Warszawa', 'city' => 'warszawa', 'country' => 'PL', 'remote' => false]], $snapshot->locations);
    }

    public function test_salary_ranges_are_stored_as_integer_minor_units(): void
    {
        $this->record($this->newRun());

        $range = SalaryRange::query()->sole();
        $this->assertSame(2_000_000, $range->amount_min_minor);
        $this->assertSame(2_800_000, $range->amount_max_minor);
        $this->assertSame('PLN', $range->currency);
        $this->assertSame(SalaryPeriod::Month, $range->period);
        $this->assertSame(TaxBasis::NetPlusVat, $range->tax_basis);
        $this->assertTrue($range->is_explicit);
        $this->assertSame('B2B', $range->contract_label);

        $b2b = TaxonomyTermRecord::query()->where('type', TaxonomyType::Contract->value)->where('code', 'b2b')->firstOrFail();
        $this->assertSame($b2b->id, $range->contract_term_id);

        $this->assertSame('bigint', DB::selectOne("SELECT data_type FROM information_schema.columns WHERE table_name = 'salary_ranges' AND column_name = 'amount_min_minor'")->data_type);
    }

    public function test_an_identical_record_in_a_new_run_adds_only_an_observation(): void
    {
        $first = $this->record($this->newRun());

        $this->clock->travelTo('2026-12-11 12:15:00');
        $second = $this->record($this->newRun());

        $this->assertSame(ObservationOutcome::Unchanged, $second->outcome);
        $this->assertFalse($second->snapshotCreated);
        $this->assertFalse($second->replayed);
        $this->assertSame($first->listingId, $second->listingId);
        $this->assertSame($first->snapshotId, $second->snapshotId);
        $this->assertNotSame($first->observationId, $second->observationId);

        $this->assertSame(1, SourceListing::query()->count());
        $this->assertSame(1, ListingSnapshot::query()->count());
        $this->assertSame(2, ListingObservation::query()->count());
        $this->assertSame(1, SalaryRange::query()->count());
        $this->assertSame(0, ListingChangeEvent::query()->count());

        $hashes = ListingObservation::query()->pluck('content_hash')->unique();
        $this->assertCount(1, $hashes);
        $this->assertSame(ListingSnapshot::query()->sole()->content_hash, $hashes->first());

        $listing = SourceListing::query()->sole();
        $this->assertEquals($this->clock->now(), $listing->last_seen_at);
        $this->assertEquals($this->clock->now(), $listing->last_checked_at);
        $this->assertEquals(new DateTimeImmutable('2026-12-11 12:00:00+00:00'), $listing->first_seen_at);
    }

    public function test_a_replay_in_the_same_run_and_kind_is_a_no_op(): void
    {
        $run = $this->newRun();
        $first = $this->record($run);

        $replay = $this->record($run);

        $this->assertSame(ObservationOutcome::Unchanged, $replay->outcome);
        $this->assertTrue($replay->replayed);
        $this->assertSame($first->observationId, $replay->observationId);
        $this->assertSame($first->snapshotId, $replay->snapshotId);
        $this->assertSame(1, ListingObservation::query()->count());
        $this->assertSame(1, ListingSnapshot::query()->count());
    }

    public function test_a_replay_with_changed_content_in_the_same_run_still_writes_nothing(): void
    {
        $run = $this->newRun();
        $this->record($run);

        $replay = $this->record($run, ['title' => 'A different title']);

        $this->assertTrue($replay->replayed);
        $this->assertSame(1, ListingSnapshot::query()->count());
        $this->assertSame(1, ListingObservation::query()->count());
    }

    public function test_a_detail_and_a_discovery_observation_in_one_run_are_both_kept(): void
    {
        $run = $this->newRun();
        $discovery = $this->record($run);

        $this->clock->travelTo('2026-12-11 12:00:05');
        $detail = $this->record($run, [], ObservationKind::Detail);

        $this->assertFalse($detail->replayed);
        $this->assertNotSame($discovery->observationId, $detail->observationId);
        $this->assertSame(2, ListingObservation::query()->count());
        $this->assertSame(1, ListingSnapshot::query()->count());

        $listing = SourceListing::query()->sole();
        $this->assertEquals($this->clock->now(), $listing->last_detail_fetched_at);
    }

    public function test_a_changed_salary_creates_snapshot_two_closes_the_first_and_writes_a_material_event(): void
    {
        $first = $this->record($this->newRun());

        $this->clock->travelTo('2026-12-12 09:00:00');
        $raise = new ObservedSalary(2_200_000, 3_000_000, 'PLN', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b', 'B2B');
        $second = $this->record($this->newRun(), ['salaries' => [$raise]]);

        $this->assertSame(ObservationOutcome::Changed, $second->outcome);
        $this->assertTrue($second->snapshotCreated);
        $this->assertNotSame($first->snapshotId, $second->snapshotId);

        $snapshots = ListingSnapshot::query()->orderBy('snapshot_number')->get();
        $this->assertCount(2, $snapshots);
        $this->assertSame([1, 2], $snapshots->pluck('snapshot_number')->all());
        $this->assertEquals($this->clock->now(), $snapshots[0]->valid_to);
        $this->assertEquals($this->clock->now(), $snapshots[1]->valid_from);
        $this->assertNull($snapshots[1]->valid_to);
        $this->assertNotSame($snapshots[0]->content_hash, $snapshots[1]->content_hash);

        $this->assertSame($snapshots[1]->id, SourceListing::query()->sole()->current_snapshot_id);
        $this->assertSame(2, SalaryRange::query()->count());
        $this->assertSame(2_200_000, SalaryRange::query()->where('snapshot_id', $snapshots[1]->id)->sole()->amount_min_minor);
        $this->assertSame(2_000_000, SalaryRange::query()->where('snapshot_id', $snapshots[0]->id)->sole()->amount_min_minor);

        $event = ListingChangeEvent::query()->sole();
        $this->assertSame(ChangeField::Salary, $event->field_code);
        $this->assertSame(ChangeMateriality::Material, $event->materiality);
        $this->assertSame($snapshots[0]->id, $event->old_snapshot_id);
        $this->assertSame($snapshots[1]->id, $event->new_snapshot_id);
        $this->assertSame(2_000_000, $event->old_value[0]['min']);
        $this->assertSame(2_200_000, $event->new_value[0]['min']);
        $this->assertEquals($this->clock->now(), $event->detected_at);
    }

    public function test_changes_to_several_fields_write_one_event_each_with_the_right_materiality(): void
    {
        $this->record($this->newRun());

        $this->clock->travelTo('2026-12-12 09:00:00');
        $this->record($this->newRun(), [
            'title' => 'Lead PHP Developer',
            'seniorityCode' => 'lead',
            'workMode' => ListingWorkMode::Remote,
            'locations' => [new ObservedLocation('remote', 'Zdalnie', 'remote', null, true)],
            'contractCodes' => ['b2b', 'employment'],
            'technologies' => [new ObservedTechnology('php', 'PHP'), new ObservedTechnology('symfony', 'Symfony')],
            'employerName' => 'Globex',
            'roleCode' => 'fullstack',
            'languageCodes' => ['en'],
            'publishedAt' => new DateTimeImmutable('2026-12-11 08:00:00+00:00'),
            'expiresAt' => new DateTimeImmutable('2027-01-10 00:00:00+00:00'),
            'description' => 'Now with a description',
        ]);

        $events = ListingChangeEvent::query()->get()->keyBy(fn (ListingChangeEvent $event): string => $event->field_code->value);

        $material = [
            ChangeField::Title, ChangeField::Seniority, ChangeField::WorkMode, ChangeField::Locations,
            ChangeField::Contract, ChangeField::Technologies,
        ];
        $minor = [
            ChangeField::Employer, ChangeField::Role, ChangeField::Languages, ChangeField::Description,
            ChangeField::PublishedAt, ChangeField::ExpiresAt,
        ];

        foreach ($material as $field) {
            $this->assertSame(ChangeMateriality::Material, $events[$field->value]->materiality, $field->value);
        }

        foreach ($minor as $field) {
            $this->assertSame(ChangeMateriality::Minor, $events[$field->value]->materiality, $field->value);
        }

        $this->assertCount(count($material) + count($minor), $events);
        $this->assertSame('Senior PHP Developer', $events['title']->old_value);
        $this->assertSame('Lead PHP Developer', $events['title']->new_value);
        $this->assertSame('senior', $events['seniority']->old_value);
        $this->assertSame('lead', $events['seniority']->new_value);
        $this->assertNull($events['expires_at']->old_value);
    }

    public function test_a_parser_or_adapter_version_bump_with_identical_content_creates_no_snapshot(): void
    {
        $this->record($this->newRun());

        $this->clock->travelTo('2026-12-12 09:00:00');
        $bumped = $this->record($this->newRun(), ['versions' => ListingFixtures::versions(parser: 'parser-2', adapter: 'adapter-2')]);

        $this->assertSame(ObservationOutcome::Unchanged, $bumped->outcome);
        $this->assertSame(1, ListingSnapshot::query()->count());
        $this->assertSame('parser-1', ListingSnapshot::query()->sole()->parser_version);
        $this->assertSame(2, ListingObservation::query()->count());
        $this->assertSame(0, ListingChangeEvent::query()->count());
    }

    public function test_the_employer_and_its_alias_are_reused_across_spellings_and_listings(): void
    {
        $this->record($this->newRun());
        $this->record($this->newRun(), ['externalId' => 'offer-2', 'canonicalUrl' => 'https://jobs.example.test/offers/offer-2', 'employerName' => 'ACME   sp. z o.o.']);
        $this->record($this->newRun(), ['externalId' => 'offer-3', 'canonicalUrl' => 'https://jobs.example.test/offers/offer-3', 'employerName' => 'Acme Sp. z o.o.']);

        $this->assertSame(1, Employer::query()->count());
        $this->assertSame(1, EmployerAlias::query()->count());
        $this->assertSame(1, SourceListing::query()->pluck('employer_id')->unique()->count());

        $employer = Employer::query()->sole();
        $this->assertSame('Acme Sp. z o.o.', $employer->canonical_name);
        $this->assertSame('acme sp z o.o', $employer->normalized_name);
    }

    public function test_another_source_with_the_same_employer_shares_the_employer_but_has_its_own_alias(): void
    {
        $otherSource = Source::factory()->create();

        $this->record($this->newRun());
        $this->app->make(RecordListingObservation::class)(
            $this->observed([], $otherSource),
            $this->context($this->newRun($otherSource)),
        );

        $this->assertSame(2, SourceListing::query()->count());
        $this->assertSame(1, Employer::query()->count());
        $this->assertSame(2, EmployerAlias::query()->count());
        $this->assertSame(2, SourceListing::query()->pluck('id')->unique()->count());
    }

    public function test_a_listing_without_an_employer_name_has_no_employer(): void
    {
        $this->record($this->newRun(), ['employerName' => null]);
        $this->record($this->newRun(), ['externalId' => 'offer-2', 'canonicalUrl' => 'https://jobs.example.test/offers/offer-2', 'employerName' => '  --  ']);

        $this->assertSame(0, Employer::query()->count());
        $this->assertSame([null, null], SourceListing::query()->pluck('employer_id')->all());
    }

    public function test_a_removed_listing_that_is_observed_again_is_reactivated(): void
    {
        $first = $this->record($this->newRun());
        SourceListing::query()->update([
            'lifecycle_status' => LifecycleStatus::Removed,
            'missing_run_count' => 4,
            'removed_at' => '2026-12-11 12:30:00+00',
        ]);

        $this->clock->travelTo('2026-12-13 08:00:00');
        $again = $this->record($this->newRun());

        $this->assertSame(ObservationOutcome::Reactivated, $again->outcome);
        $this->assertTrue($again->reactivated);
        $this->assertFalse($again->snapshotCreated);
        $this->assertSame($first->snapshotId, $again->snapshotId);

        $listing = SourceListing::query()->sole();
        $this->assertSame(LifecycleStatus::Active, $listing->lifecycle_status);
        $this->assertSame(0, $listing->missing_run_count);
        $this->assertEquals($this->clock->now(), $listing->reactivated_at);
        $this->assertEquals(new DateTimeImmutable('2026-12-11 12:30:00+00:00'), $listing->removed_at);

        $event = SourceStatusEvent::query()->orderByDesc('occurred_at')->first();
        $this->assertNotNull($event);
        $this->assertSame(LifecycleStatus::Removed, $event->from_status);
        $this->assertSame(LifecycleStatus::Active, $event->to_status);
        $this->assertSame('observed_again', $event->reason_code);
    }

    public function test_a_stale_listing_that_comes_back_with_changed_content_reports_changed_and_reactivated(): void
    {
        $this->record($this->newRun());
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Stale, 'missing_run_count' => 2]);

        $this->clock->travelTo('2026-12-13 08:00:00');
        $again = $this->record($this->newRun(), ['title' => 'Senior PHP Engineer']);

        $this->assertSame(ObservationOutcome::Changed, $again->outcome);
        $this->assertTrue($again->snapshotCreated);
        $this->assertTrue($again->reactivated);
        $this->assertSame(LifecycleStatus::Active, SourceListing::query()->sole()->lifecycle_status);
    }

    public function test_domain_events_are_dispatched_after_commit_with_ids_and_versions(): void
    {
        Event::fake([ListingDiscovered::class, ListingSnapshotChanged::class, ListingLifecycleChanged::class]);

        $first = $this->record($this->newRun());
        Event::assertDispatched(ListingDiscovered::class, fn (ListingDiscovered $event): bool => $event->listingId === $first->listingId
            && $event->snapshotId === $first->snapshotId
            && $event->hashVersion === 'content-3'
            && $event->dictionaryVersion === 'core-1'
            && $event->normalizerVersion === 'facets-1');
        Event::assertNotDispatched(ListingSnapshotChanged::class);

        $this->record($this->newRun());
        Event::assertDispatchedTimes(ListingDiscovered::class, 1);
        Event::assertNotDispatched(ListingSnapshotChanged::class);

        $changed = $this->record($this->newRun(), ['title' => 'Senior PHP Engineer']);
        Event::assertDispatched(ListingSnapshotChanged::class, fn (ListingSnapshotChanged $event): bool => $event->newSnapshotId === $changed->snapshotId
            && $event->oldSnapshotId === $first->snapshotId
            && $event->snapshotNumber === 2
            && $event->materialChange);

        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed]);
        $this->record($this->newRun(), ['title' => 'Senior PHP Engineer']);
        Event::assertDispatched(ListingLifecycleChanged::class, fn (ListingLifecycleChanged $event): bool => $event->from === LifecycleStatus::Removed
            && $event->to === LifecycleStatus::Active);
    }

    public function test_events_wait_for_the_outer_transaction_to_commit(): void
    {
        Event::fake([ListingDiscovered::class]);

        $run = $this->newRun();

        // The test itself runs inside a transaction, so open a nested one and roll it back:
        // an event queued by an outer transaction that rolls back must never be dispatched.
        try {
            DB::transaction(function () use ($run): void {
                $this->record($run);

                throw new \RuntimeException('abort the outer transaction');
            });
        } catch (\RuntimeException) {
        }

        Event::assertNotDispatched(ListingDiscovered::class);
        $this->assertSame(0, SourceListing::query()->count());
    }

    public function test_unknown_term_codes_are_kept_in_source_attributes_with_a_warning_and_no_term_is_created(): void
    {
        $termsBefore = TaxonomyTermRecord::query()->count();

        $this->record($this->newRun(), [
            'technologies' => [new ObservedTechnology('php', 'PHP'), new ObservedTechnology('brandnewlang', 'BrandNewLang')],
            'roleCode' => 'not-a-role',
            'warnings' => [['code' => 'unknown_city', 'field' => 'location', 'detail' => 'Piaseczno']],
        ]);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertNull($snapshot->role_term_id);
        $this->assertContainsEquals(['type' => 'technology', 'code' => 'brandnewlang'], $snapshot->source_attributes['unmapped_terms']);
        $this->assertContainsEquals(['type' => 'role', 'code' => 'not-a-role'], $snapshot->source_attributes['unmapped_terms']);
        $this->assertContains(['code' => 'unmapped_term', 'field' => 'technology', 'detail' => 'brandnewlang'], $snapshot->warnings);
        $this->assertContains(['code' => 'unmapped_term', 'field' => 'role', 'detail' => 'not-a-role'], $snapshot->warnings);
        $this->assertContains(['code' => 'unknown_city', 'field' => 'location', 'detail' => 'Piaseczno'], $snapshot->warnings);
        $this->assertSame($termsBefore, TaxonomyTermRecord::query()->count());
        $this->assertSame(1, SnapshotTerm::query()->where('relation', TermRelation::Skill->value)->count());
    }

    public function test_provenance_is_stored_in_source_attributes_and_does_not_change_the_hash(): void
    {
        $provenance = new ContentProvenance('https://jobs.example.test/offers/offer-1', new DateTimeImmutable('2026-12-11 11:59:58+01:00'));
        $this->record($this->newRun(), ['provenance' => $provenance]);

        $this->clock->travelTo('2026-12-12 09:00:00');
        $second = $this->record($this->newRun(), ['provenance' => new ContentProvenance('https://jobs.example.test/other', new DateTimeImmutable('2026-12-12 09:00:00+00:00'))]);

        $this->assertSame(ObservationOutcome::Unchanged, $second->outcome);

        $attributes = ListingSnapshot::query()->sole()->source_attributes;
        $this->assertSame('https://jobs.example.test/offers/offer-1', $attributes['_provenance']['url']);
        $this->assertSame('2026-12-11T10:59:58Z', $attributes['_provenance']['acquired_at']);
    }

    public function test_the_description_hash_is_stored_and_the_text_only_when_given(): void
    {
        $this->record($this->newRun(), ['descriptionHash' => hash('sha256', 'We build things.')]);

        $snapshot = ListingSnapshot::query()->sole();
        $this->assertSame(hash('sha256', 'We build things.'), $snapshot->description_hash);
        $this->assertNull($snapshot->description);

        $this->record($this->newRun(), ['externalId' => 'offer-2', 'canonicalUrl' => 'https://jobs.example.test/offers/offer-2', 'description' => 'Text kept.']);
        $kept = ListingSnapshot::query()->where('description', 'Text kept.')->sole();
        $this->assertNotNull($kept->description_hash);
    }

    public function test_the_same_canonical_url_under_another_external_id_is_rejected_without_writing_anything(): void
    {
        $this->record($this->newRun());

        try {
            $this->record($this->newRun(), ['externalId' => 'offer-2']);
            $this->fail('A canonical url that belongs to another listing must be rejected.');
        } catch (ListingIdentityConflict $conflict) {
            $this->assertStringContainsString('offer-2', $conflict->getMessage());
        }

        $this->assertSame(1, SourceListing::query()->count());
        $this->assertSame(1, ListingObservation::query()->count());
    }

    public function test_two_sequential_identical_calls_inside_one_transaction_scope_create_one_row_of_each_kind(): void
    {
        $run = $this->newRun();

        DB::transaction(function () use ($run): void {
            $first = $this->record($run);
            $second = $this->record($run);

            $this->assertSame(ObservationOutcome::Created, $first->outcome);
            $this->assertTrue($second->replayed);
        });

        $this->assertSame(1, SourceListing::query()->count());
        $this->assertSame(1, ListingSnapshot::query()->count());
        $this->assertSame(1, ListingObservation::query()->count());
        $this->assertSame(1, SalaryRange::query()->count());
        $this->assertSame(1, SourceStatusEvent::query()->count());
    }

    public function test_an_observation_delivered_out_of_order_never_makes_a_negative_validity_window(): void
    {
        $this->record($this->newRun(), [], ObservationKind::Discovery, '2026-12-12 10:00:00');
        $this->record($this->newRun(), ['title' => 'Older observation, changed'], ObservationKind::Discovery, '2026-12-11 10:00:00');

        $snapshots = ListingSnapshot::query()->orderBy('snapshot_number')->get();
        $this->assertCount(2, $snapshots);
        $this->assertEquals($snapshots[1]->valid_from, $snapshots[0]->valid_to);
        $this->assertEquals($snapshots[0]->valid_from, $snapshots[1]->valid_from);
        $this->assertEquals(new DateTimeImmutable('2026-12-12 10:00:00+00:00'), SourceListing::query()->sole()->last_seen_at);
    }

    public function test_the_database_allows_only_one_open_snapshot_per_listing(): void
    {
        $this->record($this->newRun());
        $listing = SourceListing::query()->sole();

        $this->expectException(QueryException::class);

        ListingSnapshot::factory()->create(['source_listing_id' => $listing->id, 'snapshot_number' => 2]);
    }
}
