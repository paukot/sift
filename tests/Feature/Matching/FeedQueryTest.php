<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Application\Data\FeedSort;
use App\Modules\Matching\Application\FeedQuery;
use App\Modules\Matching\Domain\FeedRankKey;
use App\Modules\Matching\Domain\InvalidFeedCursor;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedQueryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function row(array $attributes = []): ClusterFeedItemRecord
    {
        return ClusterFeedItemRecord::factory()->create(['user_id' => $this->user->id, ...$attributes]);
    }

    /**
     * @return list<string> cluster ids in feed order
     */
    private function ids(FeedCriteria $criteria = new FeedCriteria, int $limit = 100, ?User $user = null): array
    {
        $page = app(FeedQuery::class)(($user ?? $this->user)->id, $criteria, null, $limit);

        return array_map(static fn (FeedItem $item): string => $item->clusterId, $page->items);
    }

    public function test_the_feed_is_ordered_by_score_then_publication_then_first_seen_then_cluster_id(): void
    {
        $top = $this->row(['score' => 90, 'published_at' => '2026-12-01 00:00:00+00']);
        $newerPublished = $this->row(['score' => 80, 'published_at' => '2026-12-09 00:00:00+00']);
        $olderPublished = $this->row(['score' => 80, 'published_at' => '2026-12-08 00:00:00+00']);
        $unpublished = $this->row(['score' => 80, 'published_at' => null, 'first_seen_at' => '2026-12-14 00:00:00+00']);
        $newerSeen = $this->row(['score' => 70, 'published_at' => '2026-12-05 00:00:00+00', 'first_seen_at' => '2026-12-12 00:00:00+00']);
        $olderSeen = $this->row(['score' => 70, 'published_at' => '2026-12-05 00:00:00+00', 'first_seen_at' => '2026-12-11 00:00:00+00']);

        $this->assertSame(
            [$top->cluster_id, $newerPublished->cluster_id, $olderPublished->cluster_id, $unpublished->cluster_id, $newerSeen->cluster_id, $olderSeen->cluster_id],
            $this->ids(),
        );
    }

    public function test_the_cluster_id_orders_complete_ties_ascending(): void
    {
        $rows = [];
        foreach (range(1, 4) as $_) {
            $rows[] = $this->row(['score' => 75])->cluster_id;
        }
        sort($rows);

        $this->assertSame($rows, $this->ids());
    }

    public function test_paging_through_the_feed_equals_the_stable_comparator_without_gaps_or_repeats(): void
    {
        $scores = [100, 80, 80, 60, 60, 60];
        $published = ['2026-12-01 00:00:00+00', '2026-12-02 00:00:00+00', null];
        $seen = ['2026-12-10 00:00:00+00', '2026-12-11 00:00:00+00'];

        for ($i = 0; $i < 36; $i++) {
            $this->row([
                'score' => $scores[$i % count($scores)],
                'published_at' => $published[intdiv($i, 2) % count($published)],
                'first_seen_at' => $seen[intdiv($i, 3) % count($seen)],
            ]);
        }

        $expected = ClusterFeedItemRecord::query()->get()->all();
        usort($expected, static fn (ClusterFeedItemRecord $a, ClusterFeedItemRecord $b): int => FeedRankKey::compare(
            new FeedRankKey($a->score, $a->published_at?->toDateTimeImmutable(), $a->first_seen_at->toDateTimeImmutable(), $a->cluster_id),
            new FeedRankKey($b->score, $b->published_at?->toDateTimeImmutable(), $b->first_seen_at->toDateTimeImmutable(), $b->cluster_id),
        ));

        $query = app(FeedQuery::class);
        $paged = [];
        $cursor = null;
        $pages = 0;

        do {
            $page = $query($this->user->id, new FeedCriteria, $cursor, 7);
            $paged = [...$paged, ...array_map(static fn (FeedItem $item): string => $item->clusterId, $page->items)];
            $cursor = $page->nextCursor;
            $pages++;
        } while ($cursor !== null && $pages < 20);

        $this->assertSame(6, $pages);
        $this->assertSame(array_map(static fn (ClusterFeedItemRecord $record): string => $record->cluster_id, $expected), $paged);
        $this->assertSame($paged, array_values(array_unique($paged)));
    }

    public function test_the_newest_order_ignores_the_score_and_pages_without_gaps_or_repeats(): void
    {
        $published = ['2026-12-01 00:00:00+00', '2026-12-02 00:00:00+00', null];
        $seen = ['2026-12-10 00:00:00+00', '2026-12-11 00:00:00+00'];

        for ($i = 0; $i < 30; $i++) {
            $this->row([
                'score' => [100, 80, 60][$i % 3],
                'published_at' => $published[intdiv($i, 2) % count($published)],
                'first_seen_at' => $seen[intdiv($i, 3) % count($seen)],
            ]);
        }

        $expected = ClusterFeedItemRecord::query()->get()->all();
        usort($expected, static function (ClusterFeedItemRecord $a, ClusterFeedItemRecord $b): int {
            $byPublished = ($b->published_at?->getTimestamp() ?? PHP_INT_MIN) <=> ($a->published_at?->getTimestamp() ?? PHP_INT_MIN);

            return $byPublished ?: ($b->first_seen_at->getTimestamp() <=> $a->first_seen_at->getTimestamp()) ?: strcmp($a->cluster_id, $b->cluster_id);
        });

        $query = app(FeedQuery::class);
        $criteria = new FeedCriteria(sort: FeedSort::Newest);
        $paged = [];
        $cursor = null;
        $pages = 0;

        do {
            $page = $query($this->user->id, $criteria, $cursor, 7);
            $paged = [...$paged, ...array_map(static fn (FeedItem $item): string => $item->clusterId, $page->items)];
            $cursor = $page->nextCursor;
            $pages++;
        } while ($cursor !== null && $pages < 20);

        $this->assertSame(5, $pages);
        $this->assertSame(array_map(static fn (ClusterFeedItemRecord $record): string => $record->cluster_id, $expected), $paged);
    }

    public function test_the_newest_order_puts_an_unpublished_vacancy_after_every_published_one(): void
    {
        $older = $this->row(['score' => 10, 'published_at' => '2026-12-01 00:00:00+00']);
        $unpublished = $this->row(['score' => 99, 'published_at' => null, 'first_seen_at' => '2026-12-16 00:00:00+00']);
        $newer = $this->row(['score' => 20, 'published_at' => '2026-12-09 00:00:00+00']);

        $this->assertSame(
            [$newer->cluster_id, $older->cluster_id, $unpublished->cluster_id],
            $this->ids(new FeedCriteria(sort: FeedSort::Newest)),
        );
    }

    public function test_the_last_page_has_no_cursor_and_an_exact_page_is_not_followed_by_an_empty_one(): void
    {
        foreach (range(1, 4) as $_) {
            $this->row();
        }

        $page = app(FeedQuery::class)($this->user->id, new FeedCriteria, null, 4);

        $this->assertCount(4, $page->items);
        $this->assertNull($page->nextCursor);
    }

    public function test_a_page_does_not_repeat_or_skip_when_a_new_item_arrives_between_pages(): void
    {
        foreach ([90, 80, 70, 60] as $score) {
            $this->row(['score' => $score]);
        }
        $query = app(FeedQuery::class);

        $first = $query($this->user->id, new FeedCriteria, null, 2);
        $this->row(['score' => 95]);
        $this->row(['score' => 65]);
        $second = $query($this->user->id, new FeedCriteria, $first->nextCursor, 2);

        $this->assertSame([70, 65], array_map(static fn (FeedItem $item): int => $item->score, $second->items));
    }

    public function test_an_empty_feed_returns_an_empty_page(): void
    {
        $page = app(FeedQuery::class)($this->user->id);

        $this->assertSame([], $page->items);
        $this->assertNull($page->nextCursor);
    }

    public function test_a_malformed_cursor_is_refused(): void
    {
        $this->expectException(InvalidFeedCursor::class);

        app(FeedQuery::class)($this->user->id, new FeedCriteria, 'not-a-cursor');
    }

    public function test_the_page_size_is_kept_between_one_and_the_maximum(): void
    {
        foreach (range(1, 3) as $_) {
            $this->row();
        }
        $query = app(FeedQuery::class);

        $this->assertCount(1, $query($this->user->id, new FeedCriteria, null, 0)->items);
        $this->assertCount(3, $query($this->user->id, new FeedCriteria, null, 10_000)->items);
    }

    public function test_a_user_sees_only_their_own_rows(): void
    {
        $mine = $this->row();
        $other = User::factory()->create();
        ClusterFeedItemRecord::factory()->create(['user_id' => $other->id]);

        $this->assertSame([$mine->cluster_id], $this->ids());
        $this->assertCount(1, $this->ids(user: $other));
    }

    public function test_closed_clusters_are_hidden_unless_asked_for(): void
    {
        $open = $this->row(['score' => 80]);
        $closed = $this->row(['score' => 90, 'cluster_status' => 'closed']);

        $this->assertSame([$open->cluster_id], $this->ids());
        $this->assertSame([$closed->cluster_id, $open->cluster_id], $this->ids(new FeedCriteria(includeClosed: true)));
    }

    public function test_each_filter_narrows_the_feed(): void
    {
        $match = $this->row([
            'score' => 85, 'workflow_status' => 'saved', 'source_codes' => ['just_join_it', 'the_protocol'],
            'work_mode' => 'remote', 'seniority_code' => 'senior', 'has_salary' => true,
            'title' => 'Senior Laravel Engineer', 'employer_name' => 'Northwind Software',
        ]);
        $other = $this->row([
            'score' => 55, 'workflow_status' => 'new', 'source_codes' => ['bulldogjob'],
            'work_mode' => 'hybrid', 'seniority_code' => 'mid', 'has_salary' => false, 'salary_max_minor' => null,
            'title' => 'PHP Developer', 'employer_name' => 'Acme 100% Fun_Co',
        ]);
        $both = [$match->cluster_id, $other->cluster_id];

        $this->assertSame($both, $this->ids(new FeedCriteria));
        $this->assertSame([$match->cluster_id], $this->ids(new FeedCriteria(presetId: $match->preset_id)));
        $this->assertSame([$match->cluster_id], $this->ids(new FeedCriteria(minScore: 60)));
        $this->assertSame($both, $this->ids(new FeedCriteria(minScore: 55)));
        $this->assertSame([$match->cluster_id], $this->ids(new FeedCriteria(workflowStatuses: ['saved'])));
        $this->assertSame($both, $this->ids(new FeedCriteria(workflowStatuses: ['saved', 'new'])));
        $this->assertSame([$match->cluster_id], $this->ids(new FeedCriteria(sourceCode: 'the_protocol')));
        $this->assertSame([$other->cluster_id], $this->ids(new FeedCriteria(sourceCode: 'bulldogjob')));
        $this->assertSame([], $this->ids(new FeedCriteria(sourceCode: 'no_fluff_jobs')));
        $this->assertSame([$other->cluster_id], $this->ids(new FeedCriteria(workModes: ['hybrid'])));
        $this->assertSame($both, $this->ids(new FeedCriteria(workModes: ['hybrid', 'remote'])));
        $this->assertSame([$match->cluster_id], $this->ids(new FeedCriteria(seniorityCodes: ['senior'])));
        $this->assertSame([$match->cluster_id], $this->ids(new FeedCriteria(hasSalary: true)));
        $this->assertSame([$other->cluster_id], $this->ids(new FeedCriteria(hasSalary: false)));
    }

    public function test_a_vacancy_open_to_several_levels_and_modes_matches_a_filter_on_any_of_them(): void
    {
        $range = $this->row([
            'seniority_code' => 'mid', 'seniority_codes' => ['mid', 'senior'],
            'work_mode' => 'remote', 'work_modes' => ['remote', 'hybrid'],
        ]);
        $onsite = $this->row(['seniority_code' => 'junior', 'work_mode' => 'onsite']);

        $this->assertSame([$range->cluster_id], $this->ids(new FeedCriteria(seniorityCodes: ['senior'])));
        $this->assertSame([$range->cluster_id], $this->ids(new FeedCriteria(workModes: ['hybrid'])));
        $this->assertSame([$onsite->cluster_id], $this->ids(new FeedCriteria(workModes: ['onsite'])));
        $this->assertSame([], $this->ids(new FeedCriteria(seniorityCodes: ['lead'])));
    }

    public function test_text_search_matches_every_word_in_the_title_or_employer_without_wildcards(): void
    {
        $laravel = $this->row(['title' => 'Senior Laravel Engineer', 'employer_name' => 'Northwind Software', 'score' => 80]);
        $php = $this->row(['title' => 'PHP Developer', 'employer_name' => 'Acme 100% Fun_Co', 'score' => 70]);

        $this->assertSame([$laravel->cluster_id], $this->ids(new FeedCriteria(text: 'laravel')));
        $this->assertSame([$laravel->cluster_id], $this->ids(new FeedCriteria(text: 'NORTHWIND senior')));
        $this->assertSame([], $this->ids(new FeedCriteria(text: 'laravel acme')));
        $this->assertSame([$php->cluster_id], $this->ids(new FeedCriteria(text: '100%')));
        $this->assertSame([$php->cluster_id], $this->ids(new FeedCriteria(text: 'fun_co')));
        $this->assertSame([$php->cluster_id], $this->ids(new FeedCriteria(text: '%')), 'a percent sign matches itself, not everything');
        $this->assertSame([], $this->ids(new FeedCriteria(text: 'f_n')), 'an underscore is not a wildcard');
        $this->assertCount(2, $this->ids(new FeedCriteria(text: '   ')));
    }

    public function test_filters_combine_with_and_and_paging_keeps_them(): void
    {
        foreach (range(1, 6) as $number) {
            $this->row(['score' => 90 - $number, 'work_mode' => 'remote', 'has_salary' => $number % 2 === 0]);
        }
        $this->row(['score' => 99, 'work_mode' => 'hybrid', 'has_salary' => true]);
        $criteria = new FeedCriteria(minScore: 80, workModes: ['remote'], hasSalary: true);
        $query = app(FeedQuery::class);

        $first = $query($this->user->id, $criteria, null, 2);
        $second = $query($this->user->id, $criteria, $first->nextCursor, 2);

        $this->assertSame([88, 86], array_map(static fn (FeedItem $item): int => $item->score, $first->items));
        $this->assertNotNull($first->nextCursor);
        $this->assertSame([84], array_map(static fn (FeedItem $item): int => $item->score, $second->items));
        $this->assertNull($second->nextCursor);
    }

    public function test_an_item_carries_the_display_columns_and_its_cursor(): void
    {
        $row = $this->row(['published_at' => null, 'salary_max_minor' => 2_800_000, 'technologies' => ['laravel', 'php']]);

        $item = app(FeedQuery::class)($this->user->id)->items[0];

        $this->assertSame($row->cluster_id, $item->clusterId);
        $this->assertSame($row->title, $item->title);
        $this->assertNull($item->publishedAt);
        $this->assertSame(['laravel', 'php'], $item->technologies);
        $this->assertSame(2_800_000, $item->salaryMaxMinor);
        $this->assertSame('new', $item->workflowStatus);
        $this->assertTrue($item->clusterActive);
        $this->assertInstanceOf(DateTimeImmutable::class, $item->firstSeenAt);
        $this->assertSame($row->cluster_id, $item->cursor()->clusterId);
    }

    public function test_the_feed_rows_survive_without_their_cluster_record_changing(): void
    {
        $row = $this->row();

        $this->assertSame(1, JobClusterRecord::query()->whereKey($row->cluster_id)->count());
    }
}
