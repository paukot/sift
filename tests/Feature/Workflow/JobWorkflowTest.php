<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Workflow\Application\AddJobNote;
use App\Modules\Workflow\Application\BulkTransitionJobs;
use App\Modules\Workflow\Application\ExportPersonalWorkflow;
use App\Modules\Workflow\Application\RemoveJobNote;
use App\Modules\Workflow\Application\RestoreJobState;
use App\Modules\Workflow\Application\ScheduleFollowUp;
use App\Modules\Workflow\Application\TagJob;
use App\Modules\Workflow\Application\TransitionJobState;
use App\Modules\Workflow\Application\UntagJob;
use App\Modules\Workflow\Application\ViewJobWorkflow;
use App\Modules\Workflow\Application\WorkflowItemNotFound;
use App\Modules\Workflow\Application\WorkflowRejected;
use App\Modules\Workflow\Infrastructure\Models\TagRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobNoteRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateEventRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use App\Shared\Clock\Clock;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FrozenClock;
use Tests\TestCase;

/**
 * The private workflow against PostgreSQL: every transition makes an immutable
 * event, a refused change leaves no trace, state belongs to the user and the
 * vacancy, and one user can never reach another's.
 */
class JobWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private FrozenClock $clock;

    private User $user;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->user = User::factory()->create();
        $this->other = User::factory()->create();
    }

    private function vacancy(): string
    {
        $cluster = JobClusterRecord::factory()->create();
        JobClusterMemberRecord::factory()->create(['cluster_id' => $cluster->id, 'source_listing_id' => $cluster->representative_listing_id]);

        return $cluster->id;
    }

    private function move(string $clusterId, string $status, ?User $user = null, ?string $reason = null, ?string $appliedOn = null, ?string $listingId = null): void
    {
        app(TransitionJobState::class)(($user ?? $this->user)->id, $clusterId, $status, $reason, $appliedOn, $listingId);
    }

    private function statusOf(string $clusterId, ?User $user = null): string
    {
        return app(ViewJobWorkflow::class)(($user ?? $this->user)->id, $clusterId)->status()->value;
    }

    private function feedStatus(ClusterFeedItemRecord $row): string
    {
        return ClusterFeedItemRecord::query()->whereKey($row->id)->firstOrFail()->workflow_status;
    }

    /**
     * @return list<string> "from>to" of the vacancy's events, oldest first
     */
    private function trail(string $clusterId, ?User $user = null): array
    {
        return array_values(UserJobStateEventRecord::query()
            ->where('user_id', ($user ?? $this->user)->id)
            ->where('cluster_id', $clusterId)
            ->orderBy('sequence')
            ->get()
            ->map(fn (UserJobStateEventRecord $event): string => $event->old_status.'>'.$event->new_status)
            ->all());
    }

    public function test_a_vacancy_nobody_touched_reads_as_new_and_stores_nothing(): void
    {
        $clusterId = $this->vacancy();

        $view = app(ViewJobWorkflow::class)($this->user->id, $clusterId);

        $this->assertSame('new', $view->status()->value);
        $this->assertFalse($view->toArray()['isTouched']);
        $this->assertSame([], $view->toArray()['events']);
        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_every_transition_makes_an_immutable_event_in_order(): void
    {
        $clusterId = $this->vacancy();

        $this->move($clusterId, 'seen');
        $this->clock->travelTo('2026-12-11 13:00:00');
        $this->move($clusterId, 'saved', reason: 'Looks promising');
        $this->clock->travelTo('2026-12-12 09:00:00');
        $this->move($clusterId, 'applied');
        $this->move($clusterId, 'interviewing');

        $this->assertSame(['new>seen', 'seen>saved', 'saved>applied', 'applied>interviewing'], $this->trail($clusterId));
        $this->assertSame('interviewing', $this->statusOf($clusterId));

        $events = UserJobStateEventRecord::query()->orderBy('sequence')->get();
        $this->assertSame('manual', $events[1]->origin);
        $this->assertSame('Looks promising', $events[1]->reason);
        $this->assertNull($events[0]->reason);
        $this->assertSame('2026-12-11 13:00:00', $events[1]->occurred_at->utc()->format('Y-m-d H:i:s'));

        $timeline = app(ViewJobWorkflow::class)($this->user->id, $clusterId)->toArray()['events'];
        $this->assertSame(['applied>interviewing', 'saved>applied', 'seen>saved', 'new>seen'], array_map(fn (array $event): string => $event['from'].'>'.$event['to'], $timeline));
    }

    public function test_events_cannot_be_updated_or_deleted_directly(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'seen');
        $event = UserJobStateEventRecord::query()->firstOrFail();

        try {
            DB::transaction(fn () => DB::table('user_job_state_events')->where('id', $event->id)->update(['new_status' => 'saved']));
            $this->fail('An event was updated.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString('immutable', $refused->getMessage());
        }

        try {
            DB::transaction(fn () => DB::table('user_job_state_events')->where('id', $event->id)->delete());
            $this->fail('An event was deleted.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString('only deleted together with their user', $refused->getMessage());
        }

        $this->assertSame(1, UserJobStateEventRecord::query()->count());
    }

    public function test_deleting_a_user_removes_their_workflow_with_its_events(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'seen');
        $this->move($clusterId, 'saved', $this->user);
        app(AddJobNote::class)($this->user->id, $clusterId, 'note');
        app(TagJob::class)($this->user->id, $clusterId, 'remote');
        $this->move($clusterId, 'seen', $this->other);

        $this->user->forceDelete();

        $this->assertSame(0, UserJobStateRecord::query()->where('user_id', $this->user->id)->count());
        $this->assertSame(0, UserJobStateEventRecord::query()->where('user_id', $this->user->id)->count());
        $this->assertSame(0, UserJobNoteRecord::query()->count());
        $this->assertSame(0, TagRecord::query()->count());
        $this->assertSame(1, UserJobStateEventRecord::query()->count());
    }

    public function test_a_refused_move_changes_nothing_and_says_why(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'applied');

        try {
            $this->move($clusterId, 'dismissed');
            $this->fail('An applied vacancy was dismissed.');
        } catch (WorkflowRejected $rejected) {
            $this->assertSame('A vacancy that is applied cannot become dismissed.', $rejected->getMessage());
        }

        $this->assertSame('applied', $this->statusOf($clusterId));
        $this->assertSame(['new>applied'], $this->trail($clusterId));
    }

    public function test_a_refused_first_move_leaves_no_state_row_behind(): void
    {
        $clusterId = $this->vacancy();

        foreach (['new', 'interviewing', 'nonsense', 'Seen'] as $status) {
            try {
                $this->move($clusterId, $status);
                $this->fail("The move to {$status} was accepted.");
            } catch (WorkflowRejected) {
                // expected
            }
        }

        $this->assertSame(0, UserJobStateRecord::query()->count());
        $this->assertSame(0, UserJobStateEventRecord::query()->count());
    }

    public function test_an_unknown_vacancy_is_not_found(): void
    {
        $this->expectException(WorkflowItemNotFound::class);

        $this->move('3f2b1c0e-7a1d-4a8e-9d55-0c1d2e3f4a5b', 'seen');
    }

    public function test_a_reason_is_trimmed_and_limited(): void
    {
        $clusterId = $this->vacancy();

        $this->move($clusterId, 'seen', reason: "  \n ");
        $this->assertNull(UserJobStateEventRecord::query()->firstOrFail()->reason);

        $this->expectException(WorkflowRejected::class);
        $this->move($clusterId, 'saved', reason: str_repeat('a', 501));
    }

    public function test_dismissing_and_restoring_returns_the_previous_status_with_events_for_both(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'saved');
        $this->move($clusterId, 'dismissed');

        $this->assertSame('dismissed', $this->statusOf($clusterId));
        $this->assertSame(['status' => 'saved', 'label' => 'Saved'], app(ViewJobWorkflow::class)($this->user->id, $clusterId)->toArray()['restoreTo']);
        $this->assertNotNull(UserJobStateRecord::query()->firstOrFail()->dismissed_at);

        app(RestoreJobState::class)($this->user->id, $clusterId);

        $this->assertSame('saved', $this->statusOf($clusterId));
        $this->assertNull(UserJobStateRecord::query()->firstOrFail()->dismissed_at);
        $this->assertSame(['new>saved', 'saved>dismissed', 'dismissed>saved'], $this->trail($clusterId));
        $this->assertSame('restore', UserJobStateEventRecord::query()->orderByDesc('sequence')->firstOrFail()->origin);
    }

    public function test_an_archived_rejection_comes_back_as_rejected_and_a_dismissed_new_one_as_new(): void
    {
        $rejected = $this->vacancy();
        $this->move($rejected, 'applied');
        $this->move($rejected, 'rejected');
        $this->move($rejected, 'archived');
        app(RestoreJobState::class)($this->user->id, $rejected);
        $this->assertSame('rejected', $this->statusOf($rejected));

        $untouched = $this->vacancy();
        $this->move($untouched, 'dismissed');
        app(RestoreJobState::class)($this->user->id, $untouched);
        $this->assertSame('new', $this->statusOf($untouched));
    }

    public function test_a_second_dismissal_restores_to_where_the_second_one_started(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'dismissed');
        app(RestoreJobState::class)($this->user->id, $clusterId);
        $this->move($clusterId, 'shortlisted');
        $this->move($clusterId, 'dismissed');

        app(RestoreJobState::class)($this->user->id, $clusterId);

        $this->assertSame('shortlisted', $this->statusOf($clusterId));
    }

    public function test_restoring_what_is_not_dismissed_or_archived_is_refused(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'saved');

        try {
            app(RestoreJobState::class)($this->user->id, $clusterId);
            $this->fail('A saved vacancy was restored.');
        } catch (WorkflowRejected $rejected) {
            $this->assertStringContainsString('nothing to restore', $rejected->getMessage());
        }

        $this->assertSame(['new>saved'], $this->trail($clusterId));
    }

    public function test_restoring_a_vacancy_with_no_state_is_not_found(): void
    {
        $this->expectException(WorkflowItemNotFound::class);

        app(RestoreJobState::class)($this->user->id, $this->vacancy());
    }

    public function test_applying_records_the_date_and_the_source_listing_used(): void
    {
        $clusterId = $this->vacancy();
        $listingId = JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id;

        $this->move($clusterId, 'applied', appliedOn: '2026-12-09', listingId: $listingId);

        $state = UserJobStateRecord::query()->firstOrFail();
        $this->assertSame('2026-12-09', $state->applied_at?->utc()->format('Y-m-d'));
        $this->assertSame($listingId, $state->applied_listing_id);
    }

    public function test_applying_today_is_allowed_and_tomorrow_is_not(): void
    {
        $clusterId = $this->vacancy();

        try {
            $this->move($clusterId, 'applied', appliedOn: '2026-12-12');
            $this->fail('A future application date was accepted.');
        } catch (WorkflowRejected $rejected) {
            $this->assertStringContainsString('future', $rejected->getMessage());
        }

        $this->move($clusterId, 'applied', appliedOn: '2026-12-11');
        $this->assertSame('applied', $this->statusOf($clusterId));
    }

    public function test_an_application_date_or_source_only_goes_with_applying(): void
    {
        $clusterId = $this->vacancy();
        $listingId = JobClusterRecord::query()->findOrFail($clusterId)->representative_listing_id;

        try {
            $this->move($clusterId, 'saved', appliedOn: '2026-12-09');
            $this->fail('An application date was accepted on a move to saved.');
        } catch (WorkflowRejected) {
            // expected
        }

        try {
            $this->move($clusterId, 'saved', listingId: $listingId);
            $this->fail('An application source was accepted on a move to saved.');
        } catch (WorkflowRejected) {
            // expected
        }

        $this->assertSame('new', $this->statusOf($clusterId));
    }

    public function test_the_application_source_must_be_a_listing_of_the_vacancy(): void
    {
        $clusterId = $this->vacancy();
        $foreign = JobClusterRecord::factory()->create()->representative_listing_id;

        $this->expectException(WorkflowRejected::class);
        $this->expectExceptionMessage('not one of this vacancy');

        $this->move($clusterId, 'applied', listingId: $foreign);
    }

    public function test_an_impossible_application_date_is_refused(): void
    {
        $this->expectException(WorkflowRejected::class);

        $this->move($this->vacancy(), 'applied', appliedOn: '2026-02-30');
    }

    public function test_the_follow_up_is_set_changed_and_cleared_without_an_event(): void
    {
        $clusterId = $this->vacancy();
        $follow = app(ScheduleFollowUp::class);

        $follow($this->user->id, $clusterId, '2026-12-20', '  Email the recruiter ');

        $state = UserJobStateRecord::query()->firstOrFail();
        $this->assertSame('new', $state->status);
        $this->assertSame('2026-12-20', $state->follow_up_on?->format('Y-m-d'));
        $this->assertSame('Email the recruiter', $state->next_action);
        $this->assertSame(0, UserJobStateEventRecord::query()->count());

        $this->move($clusterId, 'saved');
        $this->assertSame('2026-12-20', UserJobStateRecord::query()->firstOrFail()->follow_up_on?->format('Y-m-d'));

        $follow($this->user->id, $clusterId, null, null);
        $state = UserJobStateRecord::query()->firstOrFail();
        $this->assertNull($state->follow_up_on);
        $this->assertNull($state->next_action);
        $this->assertSame('saved', $state->status);
    }

    public function test_clearing_a_follow_up_that_was_never_set_stores_nothing(): void
    {
        app(ScheduleFollowUp::class)($this->user->id, $this->vacancy(), null, '   ');

        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_a_bad_follow_up_is_refused(): void
    {
        $clusterId = $this->vacancy();
        $follow = app(ScheduleFollowUp::class);

        foreach ([['2026-13-01', null], ['soon', null], ['2026-12-20', str_repeat('a', 201)]] as [$on, $action]) {
            try {
                $follow($this->user->id, $clusterId, $on, $action);
                $this->fail('A bad follow-up was accepted.');
            } catch (WorkflowRejected) {
                // expected
            }
        }

        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_notes_are_added_newest_first_and_removed_by_their_owner_only(): void
    {
        $clusterId = $this->vacancy();
        $add = app(AddJobNote::class);

        $first = $add($this->user->id, $clusterId, "  Spoke to Anna\nabout the team ");
        $this->clock->travelTo('2026-12-11 12:05:00');
        $second = $add($this->user->id, $clusterId, 'Salary is negotiable');

        $notes = app(ViewJobWorkflow::class)($this->user->id, $clusterId)->toArray()['notes'];
        $this->assertSame(['Salary is negotiable', "Spoke to Anna\nabout the team"], array_column($notes, 'body'));

        try {
            app(RemoveJobNote::class)($this->other->id, $first->id);
            $this->fail("Another user's note was removed.");
        } catch (WorkflowItemNotFound) {
            $this->assertSame(2, UserJobNoteRecord::query()->count());
        }

        app(RemoveJobNote::class)($this->user->id, $second->id);
        $this->assertSame([$first->id], UserJobNoteRecord::query()->pluck('id')->all());
    }

    public function test_a_bad_note_or_an_unknown_vacancy_is_refused(): void
    {
        $clusterId = $this->vacancy();

        try {
            app(AddJobNote::class)($this->user->id, $clusterId, "  \n ");
            $this->fail('An empty note was accepted.');
        } catch (WorkflowRejected) {
            // expected
        }

        $this->expectException(WorkflowItemNotFound::class);
        app(AddJobNote::class)($this->user->id, '3f2b1c0e-7a1d-4a8e-9d55-0c1d2e3f4a5b', 'a note');
    }

    public function test_a_note_does_not_change_the_status(): void
    {
        $clusterId = $this->vacancy();

        app(AddJobNote::class)($this->user->id, $clusterId, 'a note');

        $this->assertSame('new', $this->statusOf($clusterId));
        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_tags_are_reused_across_vacancies_regardless_of_case(): void
    {
        $first = $this->vacancy();
        $second = $this->vacancy();
        $tag = app(TagJob::class);

        $a = $tag($this->user->id, $first, 'Remote First');
        $b = $tag($this->user->id, $second, '  remote   first ');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, TagRecord::query()->count());
        $this->assertSame('Remote First', TagRecord::query()->firstOrFail()->name);
    }

    public function test_tagging_twice_changes_nothing_and_the_limit_is_ten_per_vacancy(): void
    {
        $clusterId = $this->vacancy();
        $tag = app(TagJob::class);

        $tag($this->user->id, $clusterId, 'php');
        $tag($this->user->id, $clusterId, 'PHP');
        $this->assertCount(1, app(ViewJobWorkflow::class)($this->user->id, $clusterId)->tags);

        for ($i = 2; $i <= 10; $i++) {
            $tag($this->user->id, $clusterId, "tag-{$i}");
        }

        try {
            $tag($this->user->id, $clusterId, 'one-too-many');
            $this->fail('An eleventh tag was accepted.');
        } catch (WorkflowRejected $rejected) {
            $this->assertStringContainsString('at most 10', $rejected->getMessage());
        }

        $tag($this->user->id, $clusterId, 'PHP');
        $this->assertCount(10, app(ViewJobWorkflow::class)($this->user->id, $clusterId)->tags);
    }

    public function test_untagging_removes_the_tag_from_the_vacancy_only(): void
    {
        $first = $this->vacancy();
        $second = $this->vacancy();
        $tag = app(TagJob::class)($this->user->id, $first, 'php');
        app(TagJob::class)($this->user->id, $second, 'php');

        app(UntagJob::class)($this->user->id, $first, $tag->id);

        $this->assertSame([], app(ViewJobWorkflow::class)($this->user->id, $first)->tags);
        $this->assertCount(1, app(ViewJobWorkflow::class)($this->user->id, $second)->tags);
        $this->assertSame(['php'], app(ViewJobWorkflow::class)($this->user->id, $first)->knownTags);

        $this->expectException(WorkflowItemNotFound::class);
        app(UntagJob::class)($this->user->id, $first, $tag->id);
    }

    public function test_tags_are_private_to_their_user(): void
    {
        $clusterId = $this->vacancy();
        $mine = app(TagJob::class)($this->user->id, $clusterId, 'php');
        $theirs = app(TagJob::class)($this->other->id, $clusterId, 'PHP');

        $this->assertNotSame($mine->id, $theirs->id);
        $this->assertSame(2, TagRecord::query()->count());

        try {
            app(UntagJob::class)($this->other->id, $clusterId, $mine->id);
            $this->fail("Another user's tag was removed.");
        } catch (WorkflowItemNotFound) {
            $this->assertCount(1, app(ViewJobWorkflow::class)($this->user->id, $clusterId)->tags);
        }

        $this->assertSame(['PHP'], app(ViewJobWorkflow::class)($this->other->id, $clusterId)->knownTags);
    }

    public function test_bulk_seen_marks_new_vacancies_and_skips_the_rest(): void
    {
        [$fresh, $saved, $applied, $dismissed] = [$this->vacancy(), $this->vacancy(), $this->vacancy(), $this->vacancy()];
        $this->move($saved, 'saved');
        $this->move($applied, 'applied');
        $this->move($dismissed, 'dismissed');

        $outcome = app(BulkTransitionJobs::class)($this->user->id, [$fresh, $saved, $applied, $dismissed], 'seen');

        $this->assertSame([$fresh], $outcome->changedClusterIds);
        $this->assertEqualsCanonicalizing([$saved, $applied, $dismissed], $outcome->skippedClusterIds);
        $this->assertSame('seen', $this->statusOf($fresh));
        $this->assertSame('saved', $this->statusOf($saved));
        $this->assertSame('applied', $this->statusOf($applied));
        $this->assertSame('dismissed', $this->statusOf($dismissed));
        $this->assertSame(['new>seen'], $this->trail($fresh));
        $this->assertSame('bulk', UserJobStateEventRecord::query()->where('cluster_id', $fresh)->firstOrFail()->origin);
    }

    public function test_bulk_dismiss_writes_one_event_per_vacancy_and_never_dismisses_an_application(): void
    {
        [$a, $b, $applied] = [$this->vacancy(), $this->vacancy(), $this->vacancy()];
        $this->move($b, 'shortlisted');
        $this->move($applied, 'applied');

        $outcome = app(BulkTransitionJobs::class)($this->user->id, [$a, $b, $applied, $a], 'dismiss');

        $this->assertSame(2, $outcome->changed());
        $this->assertSame([$applied], $outcome->skippedClusterIds);
        $this->assertSame(['new>dismissed'], $this->trail($a));
        $this->assertSame(['new>shortlisted', 'shortlisted>dismissed'], $this->trail($b));
        $this->assertSame('applied', $this->statusOf($applied));
    }

    public function test_a_bulk_action_is_all_or_nothing(): void
    {
        [$a, $b] = [$this->vacancy(), $this->vacancy()];
        $ids = [$a, '3f2b1c0e-7a1d-4a8e-9d55-0c1d2e3f4a5b', $b];
        sort($ids);

        try {
            app(BulkTransitionJobs::class)($this->user->id, $ids, 'dismiss');
            $this->fail('A bulk action with an unknown vacancy was applied.');
        } catch (WorkflowItemNotFound) {
            // expected
        }

        $this->assertSame(0, UserJobStateRecord::query()->count());
        $this->assertSame(0, UserJobStateEventRecord::query()->count());
    }

    public function test_a_bulk_action_with_nothing_selected_a_bad_action_or_too_many_is_refused(): void
    {
        $bulk = app(BulkTransitionJobs::class);
        $clusterId = $this->vacancy();

        foreach ([[[], 'seen'], [[$clusterId], 'archive'], [[$clusterId], 'applied'], [array_map(static fn (): string => (string) Str::uuid(), range(1, 201)), 'seen']] as [$ids, $action]) {
            try {
                $bulk($this->user->id, $ids, $action);
                $this->fail("The bulk action {$action} was accepted.");
            } catch (WorkflowRejected) {
                // expected
            }
        }

        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_a_bulk_action_of_exactly_the_limit_with_repeated_ids_counts_distinct_vacancies(): void
    {
        $clusterId = $this->vacancy();

        $outcome = app(BulkTransitionJobs::class)($this->user->id, array_fill(0, 201, $clusterId), 'seen');

        $this->assertSame([$clusterId], $outcome->changedClusterIds);
    }

    public function test_state_is_owned_by_user_and_vacancy_so_two_users_never_see_each_other(): void
    {
        $clusterId = $this->vacancy();

        $this->move($clusterId, 'applied');
        $this->move($clusterId, 'dismissed', $this->other);
        app(AddJobNote::class)($this->user->id, $clusterId, 'private to me');
        app(TagJob::class)($this->user->id, $clusterId, 'mine');
        app(ScheduleFollowUp::class)($this->user->id, $clusterId, '2026-12-20', 'call');

        $this->assertSame('applied', $this->statusOf($clusterId));
        $this->assertSame('dismissed', $this->statusOf($clusterId, $this->other));
        $theirs = app(ViewJobWorkflow::class)($this->other->id, $clusterId)->toArray();
        $this->assertSame([], $theirs['notes']);
        $this->assertSame([], $theirs['tags']);
        $this->assertSame([], $theirs['knownTags']);
        $this->assertNull($theirs['followUpOn']);
        $this->assertSame(['new>applied'], $this->trail($clusterId));
        $this->assertSame(['new>dismissed'], $this->trail($clusterId, $this->other));
        $this->assertSame(2, UserJobStateRecord::query()->count());
    }

    public function test_the_status_is_mirrored_into_the_users_feed_row_only(): void
    {
        $clusterId = $this->vacancy();
        $mine = ClusterFeedItemRecord::factory()->create(['user_id' => $this->user->id, 'cluster_id' => $clusterId]);
        $theirs = ClusterFeedItemRecord::factory()->create([
            'user_id' => $this->other->id,
            'cluster_id' => $clusterId,
            ...$mine->only(['representative_listing_id', 'representative_snapshot_id', 'best_evaluation_id', 'preset_id', 'preset_version_id']),
        ]);
        $unrelated = ClusterFeedItemRecord::factory()->create(['user_id' => $this->user->id]);

        $this->move($clusterId, 'saved');

        $this->assertSame('saved', $this->feedStatus($mine));
        $this->assertSame('new', $this->feedStatus($theirs));
        $this->assertSame('new', $this->feedStatus($unrelated));

        app(BulkTransitionJobs::class)($this->user->id, [$unrelated->cluster_id], 'dismiss');
        $this->assertSame('dismissed', $this->feedStatus($unrelated));

        $this->move($clusterId, 'dismissed');
        app(RestoreJobState::class)($this->user->id, $clusterId);
        $this->assertSame('saved', $this->feedStatus($mine));
    }

    public function test_a_change_for_a_vacancy_outside_the_feed_is_not_an_error(): void
    {
        $clusterId = $this->vacancy();

        $this->move($clusterId, 'saved');

        $this->assertSame('saved', $this->statusOf($clusterId));
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());
    }

    public function test_the_personal_export_carries_the_users_workflow_and_nobody_elses(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'saved', reason: 'Good fit');
        $this->move($clusterId, 'applied');
        app(AddJobNote::class)($this->user->id, $clusterId, 'Spoke to Anna');
        app(TagJob::class)($this->user->id, $clusterId, 'Remote');
        app(ScheduleFollowUp::class)($this->user->id, $clusterId, '2026-12-20', 'Email back');
        $this->move($clusterId, 'dismissed', $this->other);
        app(AddJobNote::class)($this->other->id, $clusterId, 'Not mine');

        $export = app(ExportPersonalWorkflow::class)($this->user->id);

        $this->assertSame(2, $export['formatVersion']);
        $this->assertSame('2026-12-11T12:00:00+00:00', $export['exportedAt']);
        $this->assertCount(1, $export['states']);
        $this->assertSame($clusterId, $export['states'][0]['clusterId']);
        $this->assertSame('applied', $export['states'][0]['status']);
        $this->assertSame('2026-12-20', $export['states'][0]['followUpOn']);
        $this->assertSame('Email back', $export['states'][0]['nextAction']);
        $this->assertSame(['new>saved', 'saved>applied'], array_map(fn (array $event): string => $event['from'].'>'.$event['to'], $export['events']));
        $this->assertSame('Good fit', $export['events'][0]['reason']);
        $this->assertSame(['Spoke to Anna'], array_column($export['notes'], 'body'));
        $this->assertSame([['clusterId' => $clusterId, 'name' => 'Remote']], $export['tags']);
        $this->assertStringNotContainsString('Not mine', json_encode($export, JSON_THROW_ON_ERROR));
    }

    public function test_the_export_command_prints_json(): void
    {
        $clusterId = $this->vacancy();
        $this->move($clusterId, 'seen');

        $this->assertSame(0, Artisan::call('workflow:export', ['user' => $this->user->id]));
        $decoded = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('seen', $decoded['states'][0]['status']);
    }
}
