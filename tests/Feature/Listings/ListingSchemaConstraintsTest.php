<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\EmployerAlias;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The database, not the application code, is the last line of defence for the
 * identity and idempotency rules. Every test that triggers a database error
 * ends with that statement: PostgreSQL aborts the surrounding transaction.
 */
class ListingSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_external_id_on_two_sources_is_allowed(): void
    {
        SourceListing::factory()->create(['external_id' => 'same']);
        SourceListing::factory()->create(['external_id' => 'same']);

        $this->assertSame(2, SourceListing::query()->count());
    }

    public function test_a_source_cannot_have_two_listings_with_one_external_id(): void
    {
        $source = Source::factory()->create();
        SourceListing::factory()->create(['source_id' => $source->id, 'external_id' => 'dup', 'canonical_url' => 'https://x.test/1']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('source_listings_source_id_external_id_unique');

        SourceListing::factory()->create(['source_id' => $source->id, 'external_id' => 'dup', 'canonical_url' => 'https://x.test/2']);
    }

    public function test_a_source_cannot_have_two_listings_with_one_canonical_url(): void
    {
        $source = Source::factory()->create();
        SourceListing::factory()->create(['source_id' => $source->id, 'external_id' => 'a', 'canonical_url' => 'https://x.test/same']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('source_listings_source_id_canonical_url_unique');

        SourceListing::factory()->create(['source_id' => $source->id, 'external_id' => 'b', 'canonical_url' => 'https://x.test/same']);
    }

    public function test_a_listing_has_at_most_one_observation_per_run_and_kind(): void
    {
        $observation = ListingObservation::factory()->create();

        ListingObservation::factory()->detail()->create([
            'source_listing_id' => $observation->source_listing_id,
            'ingestion_run_id' => $observation->ingestion_run_id,
        ]);
        $this->assertSame(2, ListingObservation::query()->count());

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('listing_observations_listing_run_kind_unique');

        ListingObservation::factory()->create([
            'source_listing_id' => $observation->source_listing_id,
            'ingestion_run_id' => $observation->ingestion_run_id,
            'kind' => ObservationKind::Discovery,
        ]);
    }

    public function test_snapshot_numbers_are_unique_per_listing(): void
    {
        $snapshot = ListingSnapshot::factory()->closed()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('listing_snapshots_source_listing_id_snapshot_number_unique');

        ListingSnapshot::factory()->create(['source_listing_id' => $snapshot->source_listing_id, 'snapshot_number' => 1]);
    }

    public function test_a_listing_cannot_have_two_open_snapshots(): void
    {
        $snapshot = ListingSnapshot::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('listing_snapshots_one_open_per_listing_idx');

        ListingSnapshot::factory()->create(['source_listing_id' => $snapshot->source_listing_id, 'snapshot_number' => 2]);
    }

    public function test_a_snapshot_cannot_end_before_it_starts(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('listing_snapshots_validity_check');

        ListingSnapshot::factory()->create(['valid_from' => '2026-12-11 12:00:00+00', 'valid_to' => '2026-12-11 11:00:00+00']);
    }

    public function test_a_salary_minimum_cannot_exceed_its_maximum(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('salary_ranges_amounts_check');

        SalaryRange::factory()->create(['amount_min_minor' => 3_000_000, 'amount_max_minor' => 2_000_000]);
    }

    public function test_a_salary_cannot_be_negative(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('salary_ranges_amounts_check');

        SalaryRange::factory()->create(['amount_min_minor' => -1, 'amount_max_minor' => 100]);
    }

    public function test_a_salary_needs_at_least_one_bound(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('salary_ranges_amounts_check');

        SalaryRange::factory()->create(['amount_min_minor' => null, 'amount_max_minor' => null]);
    }

    public function test_an_open_ended_salary_is_allowed(): void
    {
        SalaryRange::factory()->create(['amount_min_minor' => 1_000_000, 'amount_max_minor' => null]);
        SalaryRange::factory()->create(['amount_min_minor' => null, 'amount_max_minor' => 1_000_000]);

        $this->assertSame(2, SalaryRange::query()->count());
    }

    public function test_the_lifecycle_status_is_restricted_by_the_database(): void
    {
        $listing = SourceListing::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('source_listings_lifecycle_status_check');

        DB::table('source_listings')->where('id', $listing->id)->update(['lifecycle_status' => 'deleted']);
    }

    public function test_the_snapshot_work_mode_is_restricted_by_the_database(): void
    {
        $snapshot = ListingSnapshot::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('listing_snapshots_work_mode_check');

        DB::table('listing_snapshots')->where('id', $snapshot->id)->update(['work_mode' => 'sometimes']);
    }

    public function test_an_observation_result_is_restricted_by_the_database(): void
    {
        $observation = ListingObservation::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('listing_observations_result_check');

        DB::table('listing_observations')->where('id', $observation->id)->update(['result' => 'maybe']);
    }

    public function test_an_employer_alias_is_unique_per_source_and_normalized_spelling(): void
    {
        $source = Source::factory()->create();
        $employer = Employer::factory()->create();
        $attributes = ['employer_id' => $employer->id, 'source_id' => $source->id, 'alias' => 'Acme', 'normalized_alias' => 'acme'];
        EmployerAlias::query()->create($attributes);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('employer_aliases_source_id_normalized_alias_unique');

        EmployerAlias::query()->create($attributes);
    }

    public function test_an_employer_normalized_name_is_unique(): void
    {
        Employer::factory()->create(['normalized_name' => 'acme']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('employers_normalized_name_unique');

        Employer::factory()->create(['normalized_name' => 'acme']);
    }

    public function test_a_source_with_listings_cannot_be_deleted(): void
    {
        $listing = SourceListing::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('source_listings_source_id_foreign');

        DB::table('sources')->where('id', $listing->source_id)->delete();
    }

    public function test_a_snapshot_cannot_be_deleted_while_a_listing_points_to_it(): void
    {
        $snapshot = ListingSnapshot::factory()->create();
        SourceListing::query()->whereKey($snapshot->source_listing_id)->update(['current_snapshot_id' => $snapshot->id]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('source_listings_current_snapshot_id_foreign');

        DB::table('listing_snapshots')->where('id', $snapshot->id)->delete();
    }

    public function test_no_listing_table_stores_money_or_anything_else_as_a_floating_point_number(): void
    {
        $tables = [
            'employers', 'employer_aliases', 'source_listings', 'listing_observations', 'listing_snapshots', 'salary_ranges',
            'snapshot_terms', 'listing_change_events', 'source_status_events',
        ];

        $floating = DB::table('information_schema.columns')
            ->whereIn('table_name', $tables)
            ->whereIn('data_type', ['real', 'double precision', 'numeric'])
            ->pluck('column_name', 'table_name')
            ->all();

        $this->assertSame([], $floating);
        $this->assertSame('bigint', DB::table('information_schema.columns')->where('table_name', 'salary_ranges')->where('column_name', 'amount_max_minor')->value('data_type'));
    }

    public function test_every_listing_primary_key_is_a_uuid(): void
    {
        $this->assertTrue(Str::isUuid((string) SourceListing::factory()->create()->id));
    }
}
