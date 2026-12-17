<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\Contracts\FeedMatchReader;
use App\Modules\Matching\Application\Data\ClusterMatch;
use App\Modules\Matching\Domain\PresetMatch;
use App\Modules\Sources\Infrastructure\Models\Source;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class ListingScoreAndTitleCellTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private string $adminId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:30');
        $this->adminId = (string) $this->signInAsAdmin()->getKey();
    }

    public function test_the_table_and_the_page_show_the_viewers_best_score_and_none_for_an_unmatched_listing(): void
    {
        $matched = $this->listing('m1');
        $unmatched = $this->listing('u1');

        $this->fakeMatches([
            [$this->adminId, $matched->id, 40],
            [$this->adminId, $matched->id, 88],
            ['someone-else', $matched->id, 99],
            ['someone-else', $unmatched->id, 70],
        ]);

        $rows = $this->rowsByExternalId();

        $this->assertSame(88, $rows['m1']['score']);
        $this->assertNull($rows['u1']['score']);
        $this->assertSame(88, $this->get(route('listings.show', $matched->id))->assertOk()->inertiaProps()['listing']['score']);
        $this->assertNull($this->get(route('listings.show', $unmatched->id))->assertOk()->inertiaProps()['listing']['score']);
    }

    public function test_the_published_column_carries_the_publication_time_or_nothing_to_fall_back_from(): void
    {
        $this->listing('p1', publishedAt: '2026-12-05 08:00:00+00');
        $this->listing('p2');

        $rows = $this->rowsByExternalId();

        $this->assertSame('2026-12-05T08:00:00Z', $rows['p1']['publishedAt']);
        $this->assertNull($rows['p2']['publishedAt']);
        $this->assertNotNull($rows['p2']['lastSeenAt']);
        $this->assertArrayNotHasKey('firstSeenAt', $rows['p2']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rowsByExternalId(): array
    {
        $items = $this->get(route('listings.index'))->assertOk()->inertiaProps()['listings']['items'];

        return array_combine(array_column($items, 'externalId'), $items);
    }

    private function listing(string $externalId, ?string $publishedAt = null): SourceListing
    {
        $source = Source::query()->where('code', 'fake_source')->first() ?? Source::factory()->create(['code' => 'fake_source']);

        return SourceListing::factory()->create([
            'source_id' => $source->id,
            'external_id' => $externalId,
            'employer_id' => Employer::factory()->create()->id,
            'published_at' => $publishedAt,
        ]);
    }

    /**
     * @param  list<array{string, string, int}>  $matches  owner, listing id, score
     */
    private function fakeMatches(array $matches): void
    {
        $this->app->instance(FeedMatchReader::class, new class($matches) implements FeedMatchReader
        {
            /** @param list<array{string, string, int}> $matches */
            public function __construct(private array $matches) {}

            public function currentMatches(array $listingIds): array
            {
                $found = [];

                foreach ($this->matches as [$owner, $listingId, $score]) {
                    if (in_array($listingId, $listingIds, true)) {
                        $found[] = new ClusterMatch($owner, new PresetMatch('e', $listingId, 'p', 'v', 'Preset', 1, $score, new DateTimeImmutable));
                    }
                }

                return $found;
            }
        });
    }
}
