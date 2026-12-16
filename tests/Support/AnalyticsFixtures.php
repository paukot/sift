<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\RecordListingObservation;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * A small market with known figures, on two boards, in December 2026:
 *
 * - `api`: one vacancy on both boards from the 10th, B2B net + VAT. Its posting
 *   on board A turns from hybrid into remote on the 17th.
 * - `front`: board A only, from the 10th, removed on the 16th, no salary.
 * - `lead`: board B only, from the 15th, an employment salary, gross.
 *
 * The clock stands on the 20th. Uses RecordsListings.
 */
trait AnalyticsFixtures
{
    use RecordsListings;

    protected User $owner;

    protected Source $boardB;

    /** @var array<string, string> listing id by short name */
    protected array $listings = [];

    protected function setUpMarket(): void
    {
        $this->setUpListings();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->source = $this->board('board_a', 'Board A');
        $this->boardB = $this->board('board_b', 'Board B');
        config(['sift.owner.email' => 'owner@sift.test']);
        $this->owner = User::factory()->owner()->create(['email' => 'owner@sift.test']);
        $this->actingAs($this->owner);
    }

    protected function recordMarket(): void
    {
        $b2b = [new ObservedSalary(2_000_000, 2_800_000, 'PLN', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b', 'B2B')];

        $this->posting('api-a', $this->source, '2026-12-10', ['externalId' => 'api-a', 'salaries' => $b2b]);
        $this->posting('api-b', $this->boardB, '2026-12-10', ['externalId' => 'api-b', 'salaries' => $b2b]);
        $this->sameVacancy('api-a', 'api-b');
        $this->posting('front', $this->source, '2026-12-10', [
            'externalId' => 'front', 'title' => 'Frontend Developer', 'normalizedTitle' => 'frontend developer',
            'roleCode' => 'frontend', 'salaries' => [], 'contractCodes' => [], 'technologies' => [],
        ]);
        $this->lifecycle('front', LifecycleStatus::Removed, '2026-12-16 10:00:00+00:00');
        $this->posting('lead', $this->boardB, '2026-12-15', [
            'externalId' => 'lead', 'title' => 'Lead PHP Developer', 'normalizedTitle' => 'lead php developer',
            'seniorityCode' => 'lead', 'workMode' => ListingWorkMode::Onsite, 'contractCodes' => ['employment'],
            'salaries' => [new ObservedSalary(1_800_000, 2_200_000, 'PLN', SalaryPeriod::Month, TaxBasis::Gross, true, 'employment', 'UoP')],
        ]);
        $this->posting('api-a', $this->source, '2026-12-17', ['externalId' => 'api-a', 'salaries' => $b2b, 'workMode' => ListingWorkMode::Remote]);
        $this->clock->travelTo('2026-12-20 12:00:00');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function posting(string $name, Source $source, string $day, array $overrides = []): void
    {
        $this->clock->travelTo("{$day} 09:00:00");
        $url = 'https://'.$source->code.'.example.test/offers/'.$overrides['externalId'];
        $recorded = $this->app->make(RecordListingObservation::class)(
            $this->observed(['canonicalUrl' => $url, ...$overrides], $source),
            $this->context($this->newRun($source)),
        );
        $this->listings[$name] = $recorded->listingId;
    }

    protected function lifecycle(string $name, LifecycleStatus $status, string $at): void
    {
        app(ListingRepository::class)->changeStatus($this->listings[$name], LifecycleStatus::Active, $status, 'test', null, new DateTimeImmutable($at));
    }

    /**
     * Moves the second listing into the first one's vacancy, as a merge does.
     */
    protected function sameVacancy(string $first, string $second): void
    {
        $cluster = DB::table('job_cluster_members')->where('source_listing_id', $this->listings[$first])->whereNull('removed_at')->value('cluster_id');
        DB::table('job_cluster_members')->where('source_listing_id', $this->listings[$second])->whereNull('removed_at')->update([
            'cluster_id' => $cluster,
            'decision_type' => 'suggested_confirmed',
        ]);
    }

    protected function runOn(Source $source, string $day, IngestionRunStatus $status): void
    {
        $policy = SourcePolicyRecord::query()->where('source_id', $source->id)->firstOrFail();
        IngestionRunRecord::factory()->create([
            'source_id' => $source->id,
            'source_policy_id' => $policy->id,
            'status' => $status,
            'created_at' => "{$day} 09:00:00+00",
        ]);
    }

    protected function buildFacts(string $from = '2026-12-10', string $to = '2026-12-20'): void
    {
        $this->assertSame(0, Artisan::call('analytics:rebuild', ['from' => $from, 'to' => $to]), Artisan::output());
    }

    private function board(string $code, string $name): Source
    {
        $source = Source::factory()->create(['code' => $code, 'name' => $name]);
        SourcePolicyRecord::factory()->approved()->create([
            'source_id' => $source->id,
            'metadata_permissions' => array_fill_keys(['title', 'url', 'employer', 'location', 'salary', 'technologies', 'published_at'], 'allowed'),
        ]);

        return $source;
    }
}
