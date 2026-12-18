<?php

namespace Tests\Feature\Listings;

use App\Models\User;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OperatesSources;
use Tests\TestCase;

/**
 * The score column of the listings table: the viewer's best current match score,
 * which orders and filters the page in the database.
 */
class ListingScoreSortAndFilterTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    private string $adminId;

    private RolePresetVersionRecord $firstPreset;

    private RolePresetVersionRecord $secondPreset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:30');
        $this->adminId = (string) $this->signInAsAdmin()->getKey();
        $this->firstPreset = $this->activePreset($this->adminId);
        $this->secondPreset = $this->activePreset($this->adminId);
    }

    /**
     * a: 90. b: best of 40 and 70. c: no evaluation. d: not eligible. e: only someone else's preset. f: only a disabled
     * preset. g: 70 on a snapshot that is no longer current. h: 90, then a newer evaluation of the same snapshot at 20.
     */
    private function seedScores(): void
    {
        $other = $this->activePreset((string) User::factory()->create()->getKey());
        $disabled = $this->activePreset($this->adminId, enabled: false);

        $this->evaluate($this->listing('a'), $this->firstPreset, 90);
        $b = $this->listing('b');
        $this->evaluate($b, $this->firstPreset, 40);
        $this->evaluate($b, $this->secondPreset, 70);
        $this->listing('c');
        $this->evaluate($this->listing('d'), $this->firstPreset, 95, eligible: false);
        $this->evaluate($this->listing('e'), $other, 99);
        $this->evaluate($this->listing('f'), $disabled, 99);

        $g = $this->listing('g');
        $old = ListingSnapshot::factory()->create(['source_listing_id' => $g->id, 'snapshot_number' => 2, 'valid_to' => '2026-12-12 00:00:00+00']);
        MatchEvaluationRecord::factory()->create(['snapshot_id' => $old->id, 'source_listing_id' => $g->id, 'preset_version_id' => $this->firstPreset->id, 'score' => 70]);

        $h = $this->listing('h');
        $this->evaluate($h, $this->firstPreset, 90, at: '2026-12-10 12:00:00+00');
        $this->evaluate($h, $this->firstPreset, 20, at: '2026-12-11 12:00:00+00');
    }

    public function test_the_score_orders_the_table_with_unmatched_listings_last_in_both_directions(): void
    {
        $this->seedScores();

        $this->assertSame('abh', substr($this->order(['sort' => 'score', 'dir' => 'desc']), 0, 3));
        $this->assertSame('hba', substr($this->order(['sort' => 'score', 'dir' => 'asc']), 0, 3));
        $this->assertSame(['c', 'd', 'e', 'f', 'g'], $this->unmatched(['sort' => 'score', 'dir' => 'desc']));
        $this->assertSame(['c', 'd', 'e', 'f', 'g'], $this->unmatched(['sort' => 'score', 'dir' => 'asc']));
        $this->assertSame(['key' => 'score', 'direction' => 'asc'], $this->props(['sort' => 'score'])['sort']);
    }

    public function test_the_minimum_score_keeps_only_listings_the_viewer_matches_that_well(): void
    {
        $this->seedScores();

        $this->assertSame(['a'], str_split($this->order(['min_score' => '80', 'sort' => 'score', 'dir' => 'desc'])));
        $this->assertSame(['a', 'b'], str_split($this->order(['min_score' => '50', 'sort' => 'score', 'dir' => 'desc'])));
        $this->assertSame(['a', 'b', 'h'], str_split($this->order(['min_score' => '1', 'sort' => 'score', 'dir' => 'desc'])));
        $this->assertSame('80', $this->props(['min_score' => '80'])['filters']['min_score']);
        $this->assertSame('', $this->props([])['filters']['min_score']);
    }

    public function test_the_filter_works_with_the_other_filters_and_paging_links_keep_it(): void
    {
        $this->seedScores();

        $this->assertSame('', $this->order(['min_score' => '50', 'q' => 'nothing like it']));
        $this->assertSame('ab', $this->order(['min_score' => '50', 'status' => 'active', 'sort' => 'score', 'dir' => 'desc']));
        $this->assertSame('', $this->order(['min_score' => '50', 'status' => 'removed']));

        $links = $this->props(['min_score' => '1', 'sort' => 'score', 'dir' => 'desc'])['listings'];
        $this->assertNull($links['pagination']['nextUrl']);
    }

    public function test_the_score_shown_is_the_one_that_orders(): void
    {
        $this->seedScores();

        $items = $this->props(['sort' => 'score', 'dir' => 'desc'])['listings']['items'];

        $this->assertSame(['a' => 90, 'b' => 70, 'h' => 20], array_slice(array_column($items, 'score', 'externalId'), 0, 3, true));
    }

    public function test_an_invalid_minimum_score_is_rejected(): void
    {
        foreach (['0', '101', 'high', '-5'] as $value) {
            $this->get(route('listings.index', ['min_score' => $value]))->assertSessionHasErrors('min_score');
        }
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function props(array $query): array
    {
        return $this->get(route('listings.index', $query))->assertOk()->inertiaProps();
    }

    /**
     * @param  array<string, string>  $query
     */
    private function order(array $query): string
    {
        return implode('', array_column($this->props($query)['listings']['items'], 'externalId'));
    }

    /**
     * The listings without a score, in the order the page shows them.
     *
     * @param  array<string, string>  $query
     * @return list<string>
     */
    private function unmatched(array $query): array
    {
        $items = $this->props($query)['listings']['items'];

        return array_values(array_map(static fn (array $item): string => $item['externalId'], array_filter($items, static fn (array $item): bool => $item['score'] === null)));
    }

    private function activePreset(string $ownerId, bool $enabled = true): RolePresetVersionRecord
    {
        $preset = RolePresetRecord::factory()->create(['owner_user_id' => $ownerId, 'enabled' => $enabled]);
        $version = RolePresetVersionRecord::factory()->create(['preset_id' => $preset->id]);
        $preset->forceFill(['active_version_id' => $version->id])->save();

        return $version;
    }

    private function listing(string $externalId): SourceListing
    {
        $source = Source::query()->where('code', 'fake_source')->first() ?? Source::factory()->create(['code' => 'fake_source']);
        $listing = SourceListing::factory()->create(['source_id' => $source->id, 'external_id' => $externalId, 'published_at' => '2026-12-05 08:00:00+00']);
        $snapshot = ListingSnapshot::factory()->create(['source_listing_id' => $listing->id]);

        $listing->forceFill(['current_snapshot_id' => $snapshot->id])->save();

        return $listing;
    }

    private function evaluate(SourceListing $listing, RolePresetVersionRecord $version, int $score, bool $eligible = true, string $at = '2026-12-10 12:00:00+00'): void
    {
        MatchEvaluationRecord::factory()->create([
            'snapshot_id' => $listing->current_snapshot_id,
            'source_listing_id' => $listing->id,
            'preset_version_id' => $version->id,
            'score' => $score,
            'eligible' => $eligible,
            'evaluated_at' => $at,
        ]);
    }
}
