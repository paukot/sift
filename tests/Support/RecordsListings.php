<?php

namespace Tests\Support;

use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\Data\ObservedListing;
use App\Modules\Listings\Application\Data\RecordedObservation;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Shared\Clock\Clock;
use DateTimeImmutable;

/**
 * Helpers for tests that record listings against PostgreSQL. The using test
 * class must use RefreshDatabase, call setUpListings() from setUp() and seed
 * the taxonomy when it needs term ids.
 */
trait RecordsListings
{
    protected FrozenClock $clock;

    protected Source $source;

    protected function setUpListings(): void
    {
        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->source = Source::factory()->create();
    }

    protected function newRun(?Source $source = null): IngestionRunRecord
    {
        $source ??= $this->source;
        $policy = SourcePolicyRecord::query()->where('source_id', $source->id)->first()
            ?? SourcePolicyRecord::factory()->create(['source_id' => $source->id]);

        return IngestionRunRecord::factory()->create(['source_id' => $source->id, 'source_policy_id' => $policy->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function observed(array $overrides = [], ?Source $source = null): ObservedListing
    {
        return ListingFixtures::observed(($source ?? $this->source)->id, $overrides);
    }

    protected function context(IngestionRunRecord $run, ObservationKind $kind = ObservationKind::Discovery, ?string $observedAt = null): ObservationContext
    {
        return new ObservationContext(
            runId: $run->id,
            kind: $kind,
            observedAt: new DateTimeImmutable($observedAt ?? $this->clock->now()->toIso8601String()),
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function record(IngestionRunRecord $run, array $overrides = [], ObservationKind $kind = ObservationKind::Discovery, ?string $observedAt = null): RecordedObservation
    {
        return $this->app->make(RecordListingObservation::class)($this->observed($overrides), $this->context($run, $kind, $observedAt));
    }
}
