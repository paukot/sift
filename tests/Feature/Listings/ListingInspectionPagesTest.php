<?php

namespace Tests\Feature\Listings;

use App\Models\User;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Listings\Domain\ChangeField;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SnapshotTerm;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class ListingInspectionPagesTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private const NOW = '2026-12-11 12:00:30';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt(self::NOW);
        $this->seedSources();
    }

    public function test_guests_and_non_admins_cannot_access_listing_pages(): void
    {
        $listing = $this->createListingWithSnapshot($this->source('fake_source')->id);

        $this->get(route('listings.index'))->assertRedirect(route('login'));
        $this->get(route('listings.show', $listing->id))->assertRedirect(route('login'));

        config(['sift.admin.email' => self::ADMIN_EMAIL]);
        $this->actingAs(User::factory()->create(['email' => 'intruder@sift.test']));

        $this->get(route('listings.index'))->assertForbidden();
        $this->get(route('listings.show', $listing->id))->assertForbidden();
    }

    public function test_index_filters_by_source_status_text_work_mode_seniority_and_salary(): void
    {
        $senior = TaxonomyTermRecord::factory()->ofType(TaxonomyType::Seniority)->create([
            'code' => 'senior',
            'display_name' => 'Senior',
        ]);
        $mid = TaxonomyTermRecord::factory()->ofType(TaxonomyType::Seniority)->create([
            'code' => 'mid',
            'display_name' => 'Mid',
        ]);
        $b2b = TaxonomyTermRecord::factory()->ofType(TaxonomyType::Contract)->create([
            'code' => 'b2b',
            'display_name' => 'B2B',
        ]);

        $fakeSource = $this->source('fake_source');
        $otherSource = $this->source('no_fluff_jobs');

        $acme = Employer::factory()->create([
            'canonical_name' => 'Acme Software Labs',
            'normalized_name' => 'acme software labs',
        ]);
        $beta = Employer::factory()->create([
            'canonical_name' => 'Beta 100% Corp',
            'normalized_name' => 'beta 100% corp',
        ]);

        $target = $this->createListingWithSnapshot($fakeSource->id, [
            'lifecycle_status' => LifecycleStatus::Active,
            'employer_id' => $acme->id,
            'last_seen_at' => '2026-12-11 12:00:00+00',
        ], [
            'title' => 'Senior PHP Platform Engineer',
            'normalized_title' => 'senior php platform engineer',
            'seniority_term_id' => $senior->id,
            'work_mode' => ListingWorkMode::Remote,
        ]);

        SalaryRange::factory()->create([
            'snapshot_id' => $target->current_snapshot_id,
            'contract_term_id' => $b2b->id,
            'contract_label' => null,
            'amount_min_minor' => 2_000_000,
            'amount_max_minor' => 2_500_000,
            'currency' => 'PLN',
            'period' => SalaryPeriod::Month,
            'tax_basis' => TaxBasis::NetPlusVat,
            'is_explicit' => true,
        ]);

        $staleUnsalaried = $this->createListingWithSnapshot($otherSource->id, [
            'lifecycle_status' => LifecycleStatus::Stale,
            'employer_id' => $beta->id,
            'last_seen_at' => '2026-12-11 11:00:00+00',
        ], [
            'title' => 'Mid QA Automation Engineer',
            'normalized_title' => 'mid qa automation engineer',
            'seniority_term_id' => $mid->id,
            'work_mode' => ListingWorkMode::Hybrid,
        ]);

        $this->signInAsAdmin();

        $this->get(route('listings.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Listings/Index')
                ->has('listings.items', 2)
                ->where('listings.items.0.id', $target->id)
                ->where('listings.items.0.salaries.0.contractLabel', 'B2B')
                ->where('listings.items.0.salaries.0.formatted', '20 000–25 000 PLN / month, net + VAT')
                ->where('listings.items.1.id', $staleUnsalaried->id)
            );

        $this->get(route('listings.index', [
            'source' => 'fake_source',
            'status' => 'active',
            'q' => 'Acme',
            'work_mode' => 'remote',
            'seniority' => 'senior',
            'has_salary' => '1',
        ]))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('listings.items', 1)
            ->where('listings.items.0.id', $target->id)
            ->where('filters.source', 'fake_source')
            ->where('filters.has_salary', '1')
        );

        // Percent wildcard in search query must be treated literally, not match everything.
        $this->get(route('listings.index', ['q' => '100%']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('listings.items', 1)
                ->where('listings.items.0.id', $staleUnsalaried->id)
            );

        $this->get(route('listings.index', ['has_salary' => '0']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('listings.items', 1)
                ->where('listings.items.0.id', $staleUnsalaried->id)
            );

        $this->get(route('listings.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
        $this->get(route('listings.index', ['work_mode' => 'space']))->assertSessionHasErrors('work_mode');
        $this->get(route('listings.index', ['page' => 0]))->assertSessionHasErrors('page');
    }

    public function test_pagination_keeps_stable_order_and_query_string_across_pages_without_n_plus_one(): void
    {
        $source = $this->source('fake_source');
        $employer = Employer::factory()->create();

        for ($i = 0; $i < 55; $i++) {
            $listing = $this->createListingWithSnapshot($source->id, [
                'employer_id' => $employer->id,
                'first_seen_at' => sprintf('2026-12-11 10:%02d:00+00', intdiv($i, 2)),
                'last_seen_at' => sprintf('2026-12-11 10:%02d:00+00', intdiv($i, 2)),
            ]);

            SalaryRange::factory()->create([
                'snapshot_id' => $listing->current_snapshot_id,
            ]);
        }

        $this->signInAsAdmin();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $this->get(route('listings.index', ['source' => 'fake_source', 'status' => 'active']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('listings.items', 50)
                ->where('listings.pagination.page', 1)
                ->where('listings.pagination.total', 55)
                ->where('listings.pagination.from', 1)
                ->where('listings.pagination.to', 50)
                ->where('listings.pagination.lastPage', 2)
                ->where('listings.pagination.previousUrl', null)
                ->whereNot('listings.pagination.nextUrl', null)
            );

        $queries = array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => ! str_contains($query['query'], 'users')
                && ! str_contains($query['query'], 'sessions'),
        );
        DB::disableQueryLog();

        // Includes the one lookup of the companies the admin has blocked, the count behind "of N", and the
        // two lookups behind the Applied badge (the vacancies of the page, then the viewer's states of them).
        $this->assertLessThanOrEqual(12, count($queries));

        /** @var array<string, mixed> $firstPageData */
        $firstPageData = $first->viewData('page');
        $nextUrl = (string) $firstPageData['props']['listings']['pagination']['nextUrl'];
        $this->assertStringContainsString('source=fake_source', $nextUrl);
        $this->assertStringContainsString('status=active', $nextUrl);
        $this->assertStringContainsString('page=2', $nextUrl);

        $firstIds = array_column($firstPageData['props']['listings']['items'], 'id');

        $second = $this->get($nextUrl)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('listings.items', 5)
                ->where('listings.pagination.page', 2)
                ->where('listings.pagination.from', 51)
                ->where('listings.pagination.to', 55)
                ->whereNot('listings.pagination.previousUrl', null)
                ->where('listings.pagination.nextUrl', null)
            );

        /** @var array<string, mixed> $secondPageData */
        $secondPageData = $second->viewData('page');
        $secondIds = array_column($secondPageData['props']['listings']['items'], 'id');

        $this->assertSame([], array_intersect($firstIds, $secondIds));

        $expectedOrder = SourceListing::query()
            ->orderByDesc('last_seen_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $this->assertSame($expectedOrder, [...$firstIds, ...$secondIds]);
    }

    public function test_detail_page_shows_snapshots_changes_recent_100_observations_salaries_terms_and_inert_hostile_text(): void
    {
        $role = TaxonomyTermRecord::factory()->ofType(TaxonomyType::Role)->create([
            'code' => 'backend-engineer',
            'display_name' => 'Backend Engineer',
        ]);
        $skill = TaxonomyTermRecord::factory()->ofType(TaxonomyType::Technology)->create([
            'code' => 'php',
            'display_name' => 'PHP',
        ]);

        $source = $this->source('fake_source');
        $run = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');

        $hostileEmployer = Employer::factory()->create([
            'canonical_name' => '<script>alert("employer")</script> Labs',
            'normalized_name' => 'script alert employer labs',
        ]);

        $listing = SourceListing::factory()->create([
            'source_id' => $source->id,
            'employer_id' => $hostileEmployer->id,
            'canonical_url' => 'https://example.test/offers/hostile-1',
        ]);

        $snap1 = ListingSnapshot::factory()->closed('2026-12-11 11:00:00+00')->create([
            'source_listing_id' => $listing->id,
            'snapshot_number' => 1,
            'observed_at' => '2026-12-11 10:00:00+00',
            'valid_from' => '2026-12-11 10:00:00+00',
            'title' => 'Initial Title',
            'normalized_title' => 'initial title',
            'employer_id' => $hostileEmployer->id,
        ]);

        $snap2 = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'snapshot_number' => 2,
            'valid_from' => '2026-12-11 11:00:00+00',
            'title' => '<img src=x onerror=alert(1)> Senior PHP',
            'normalized_title' => 'senior php',
            'description' => 'Plain text only: <b>should stay escaped</b>',
            'employer_id' => $hostileEmployer->id,
            'role_term_id' => $role->id,
            'work_mode' => ListingWorkMode::Remote,
            'warnings' => ['<script>unknown_city</script>'],
        ]);

        $listing->forceFill(['current_snapshot_id' => $snap2->id])->save();

        SalaryRange::factory()->inferred()->create([
            'snapshot_id' => $snap2->id,
            'contract_label' => 'UoP',
            'amount_min_minor' => 1_800_000,
            'amount_max_minor' => null,
            'currency' => 'PLN',
            'period' => SalaryPeriod::Month,
            'tax_basis' => TaxBasis::Gross,
        ]);

        SnapshotTerm::query()->create([
            'snapshot_id' => $snap2->id,
            'term_id' => $skill->id,
            'relation' => TermRelation::Skill,
            'requirement' => TermRequirement::Required,
            'confidence' => 95,
            'evidence' => ['source' => 'title'],
        ]);

        ListingChangeEvent::query()->create([
            'source_listing_id' => $listing->id,
            'old_snapshot_id' => $snap1->id,
            'new_snapshot_id' => $snap2->id,
            'field_code' => ChangeField::Title,
            'old_value' => 'Initial Title',
            'new_value' => '<img src=x onerror=alert(1)> Senior PHP',
            'materiality' => ChangeMateriality::Material,
            'detected_at' => '2026-12-11 11:00:00+00',
        ]);

        SourceStatusEvent::query()->create([
            'source_listing_id' => $listing->id,
            'from_status' => null,
            'to_status' => LifecycleStatus::Active,
            'reason_code' => 'discovered',
            'ingestion_run_id' => $run->id,
            'occurred_at' => '2026-12-11 10:00:00+00',
        ]);

        for ($i = 0; $i < 105; $i++) {
            $obsRun = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');
            ListingObservation::query()->create([
                'source_listing_id' => $listing->id,
                'ingestion_run_id' => $obsRun->id,
                'kind' => ObservationKind::Discovery,
                'observed_at' => sprintf('2026-12-11 08:%02d:%02d+00', intdiv($i, 60), $i % 60),
                'result' => ObservationResult::Present,
                'http_status' => 200,
            ]);
        }

        $this->signInAsAdmin();

        $this->get(route('listings.show', $listing->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Listings/Show')
                ->where('listing.id', $listing->id)
                ->where('listing.source.code', 'fake_source')
                ->where('listing.source.showSourceName', true)
                ->where('listing.canonicalUrl', 'https://example.test/offers/hostile-1')
                ->where('listing.employer.canonicalName', '<script>alert("employer")</script> Labs')
                ->where('listing.currentSnapshot.title', '<img src=x onerror=alert(1)> Senior PHP')
                ->where('listing.currentSnapshot.roleName', 'Backend Engineer')
                ->where('listing.currentSnapshot.warnings.0.code', '<script>unknown_city</script>')
                ->where('listing.currentSnapshot.salaryRanges.0.isExplicit', false)
                ->where('listing.currentSnapshot.salaryRanges.0.formatted', 'from 18 000 PLN / month, gross')
                ->where('listing.currentSnapshot.termsByRelation.skill.0.code', 'php')
                ->where('listing.currentSnapshot.termsByRelation.skill.0.confidence', 95)
                ->has('listing.snapshots', 2)
                ->where('listing.snapshots.0.snapshotNumber', 2)
                ->where('listing.snapshots.0.changes.0.fieldCode', 'title')
                ->where('listing.snapshots.0.changes.0.materiality', 'material')
                ->has('listing.observations', 100)
                ->has('listing.statusEvents', 1)
            );
    }

    public function test_warnings_stored_as_bare_codes_before_normalisation_read_like_current_ones(): void
    {
        $source = $this->source('fake_source');
        $listing = $this->createListingWithSnapshot($source->id, snapshotAttributes: [
            'warnings' => [
                'salary_period_unknown',
                'unmapped_term:technology:htmx',
                ['code' => 'unmapped_term', 'field' => 'technology', 'detail' => 'alpine'],
            ],
        ]);

        $this->signInAsAdmin();

        $this->get(route('listings.show', $listing->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('listing.currentSnapshot.warnings', 2)
                ->where('listing.currentSnapshot.warnings.0.code', 'salary_period_unknown')
                ->where('listing.currentSnapshot.warnings.1.code', 'unmapped_term')
                ->where('listing.currentSnapshot.warnings.1.details', ['htmx', 'alpine'])
            );
    }

    public function test_unknown_or_malformed_listing_id_returns_404(): void
    {
        $this->signInAsAdmin();

        $this->get(route('listings.show', (string) Str::uuid7()))->assertNotFound();
        $this->get('/listings/not-a-uuid')->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $listingAttributes
     * @param  array<string, mixed>  $snapshotAttributes
     */
    private function createListingWithSnapshot(
        string $sourceId,
        array $listingAttributes = [],
        array $snapshotAttributes = [],
    ): SourceListing {
        $listing = SourceListing::factory()->create([
            'source_id' => $sourceId,
            ...$listingAttributes,
        ]);

        $snapshot = ListingSnapshot::factory()->create([
            'source_listing_id' => $listing->id,
            'employer_id' => $listing->employer_id,
            ...$snapshotAttributes,
        ]);

        $listing->forceFill(['current_snapshot_id' => $snapshot->id])->save();

        return $listing->refresh();
    }
}
