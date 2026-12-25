<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use App\Modules\Notifications\Infrastructure\Models\NotificationRuleModel;
use App\Modules\Workflow\Infrastructure\Models\ExternalApplicationRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * Nothing the user applied to goes quiet: follow-ups set on their own, the days
 * without news, and the daily reminder.
 */
class FollowUpTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->setUpListings();
        CarbonImmutable::setTestNow($this->clock->now());
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->user = User::factory()->create(['timezone' => 'Europe/Warsaw']);
        $this->actingAs($this->user);
    }

    #[DataProvider('applicationDates')]
    public function test_applying_sets_the_follow_up_a_week_later_or_tomorrow_when_that_has_passed(string $appliedOn, string $followUpOn): void
    {
        $clusterId = $this->vacancy('offer-1');

        $this->apply($clusterId, $appliedOn)->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Follow-up set for'));

        $this->assertSame($followUpOn, $this->followUpOf($clusterId));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function applicationDates(): array
    {
        return [
            'today' => ['2026-12-11', '2026-12-18'],
            'a week ago' => ['2026-12-04', '2026-12-11'],
            'long ago' => ['2026-11-20', '2026-12-12'],
        ];
    }

    public function test_a_date_the_user_chose_is_kept(): void
    {
        $clusterId = $this->vacancy('offer-1');
        $this->put(route('workflow.follow-up', $clusterId), ['follow_up_on' => '2026-12-30', 'next_action' => 'Call them']);

        $this->apply($clusterId, '2026-12-11');

        $this->assertSame('2026-12-30', $this->followUpOf($clusterId));
    }

    public function test_no_follow_up_is_set_when_the_user_turned_it_off_or_left_it_empty_in_the_form(): void
    {
        $tracked = $this->vacancy('offer-1');
        $this->post(route('applications.track'), ['cluster_id' => $tracked, 'applied_on' => '2026-12-11', 'status' => 'applied', 'follow_up_on' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->followUpOf($tracked));

        $this->user->update(['follow_up_days' => null]);
        $marked = $this->vacancy('offer-2');
        $this->apply($marked, '2026-12-11');
        $this->assertNull($this->followUpOf($marked));
    }

    public function test_a_follow_up_can_be_finished_postponed_or_answered_with_a_rejection_from_the_dashboard(): void
    {
        $applied = $this->vacancy('offer-1');
        $this->apply($applied, '2026-12-04');
        $entry = ExternalApplicationRecord::factory()->create(['user_id' => $this->user->id, 'title' => 'By hand', 'follow_up_on' => '2026-12-10', 'status' => 'applied']);
        $saved = $this->vacancy('offer-2', ['title' => 'Only saved']);
        $this->put(route('workflow.follow-up', $saved), ['follow_up_on' => '2026-12-12']);

        $followUps = $this->followUps();
        $this->assertSame(['By hand' => true, 'Senior PHP Developer' => true, 'Only saved' => false], array_column($followUps, 'canBeRejected', 'title'));
        $this->assertSame('2026-12-18', $followUps[0]['laterOn']);

        $this->put($followUps[0]['urls']['followUp'], ['follow_up_on' => '2026-12-18', 'next_action' => 'Write again'])->assertSessionHas('success');
        $this->assertSame(['2026-12-18', 'Write again'], [$entry->refresh()->follow_up_on?->format('Y-m-d'), $entry->next_action]);

        $this->post($followUps[1]['urls']['status'], ['status' => 'rejected'])->assertSessionHas('success');
        $this->put($followUps[2]['urls']['followUp'], ['follow_up_on' => null, 'next_action' => null]);
        $this->assertSame(['By hand'], array_column($this->followUps(), 'title'));

        $this->post($followUps[0]['urls']['status'], ['status' => 'rejected'])->assertSessionHas('success');
        $this->assertSame([], $this->followUps());
    }

    public function test_the_applications_page_says_how_long_each_open_application_has_been_quiet_and_sorts_by_it(): void
    {
        $waiting = $this->vacancy('offer-1');
        $this->apply($waiting, '2026-12-01');
        $moved = $this->vacancy('offer-2', ['title' => 'Interview soon']);
        $this->apply($moved, '2026-11-01');
        $this->post(route('workflow.status', $moved), ['status' => 'interviewing']);
        $closed = $this->vacancy('offer-3', ['title' => 'Turned down']);
        $this->apply($closed, '2026-11-01');
        $this->post(route('workflow.status', $closed), ['status' => 'rejected']);
        ExternalApplicationRecord::factory()->create(['user_id' => $this->user->id, 'title' => 'By hand', 'applied_on' => '2026-12-03', 'status' => 'applied']);
        $this->moveTo('2026-12-13 09:00:00');

        // A follow-up is the user's own plan, not news from the company.
        $this->put(route('workflow.follow-up', $moved), ['follow_up_on' => '2026-12-30']);

        $rows = $this->get(route('applications.index', ['sort' => 'quiet', 'dir' => 'desc']))->assertOk()->inertiaProps('rows');

        $this->assertSame(['Senior PHP Developer' => 12, 'By hand' => 10, 'Interview soon' => 2, 'Turned down' => null], array_column($rows, 'quietDays', 'title'));
    }

    public function test_the_daily_reminder_says_what_needs_attention_once_a_day_at_the_users_hour(): void
    {
        $channel = $this->reminderRule(hour: 8);
        $due = $this->vacancy('due', ['title' => 'Waiting for an answer', 'expiresAt' => null]);
        $this->apply($due, '2026-12-04');
        $this->put(route('workflow.follow-up', $due), ['follow_up_on' => '2026-12-12', 'next_action' => 'Private plan']);
        $closing = $this->vacancy('closing', ['title' => 'Closing on Monday', 'expiresAt' => new DateTimeImmutable('2026-12-14 20:00:00+00:00')]);
        $this->post(route('workflow.status', $closing), ['status' => 'saved']);
        $later = $this->vacancy('later', ['title' => 'Open for weeks', 'expiresAt' => new DateTimeImmutable('2026-12-30 20:00:00+00:00')]);
        $this->post(route('workflow.status', $later), ['status' => 'saved']);
        $gone = $this->vacancy('gone', ['title' => 'No longer listed']);
        $this->apply($gone, '2026-12-11');
        $this->takeDown('gone', '2026-12-11 18:00:00');
        ExternalApplicationRecord::factory()->create(['user_id' => $this->user->id, 'title' => 'Rejected by hand', 'follow_up_on' => '2026-12-01', 'status' => 'rejected']);

        $this->moveTo('2026-12-12 06:10:00');
        Artisan::call('notifications:digest');
        $this->assertDatabaseCount('notification_outbox', 0);

        // 08:10 in Warsaw.
        $this->moveTo('2026-12-12 07:10:00');
        Artisan::call('notifications:digest');
        Artisan::call('notifications:digest');

        $messages = $this->delivered($channel);
        $this->assertCount(1, $messages);
        foreach (['Follow up (1)', 'Waiting for an answer', 'Closing soon (1)', 'Closing on Monday', 'Taken down since you applied (1)', 'No longer listed'] as $expected) {
            $this->assertStringContainsString($expected, $messages[0]);
        }
        foreach (['Private plan', 'Open for weeks', 'Rejected by hand'] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $messages[0]);
        }

        // The next day the taken down vacancy has been told; the rest still stands.
        $this->moveTo('2026-12-13 07:10:00');
        Artisan::call('notifications:digest');
        $messages = $this->delivered($channel);
        $this->assertCount(2, $messages);
        $this->assertStringNotContainsString('No longer listed', $messages[1]);
    }

    public function test_no_reminder_is_sent_when_nothing_needs_attention(): void
    {
        $channel = $this->reminderRule(hour: 8);
        $this->apply($this->vacancy('offer-1'), '2026-12-11');

        $this->moveTo('2026-12-12 07:10:00');
        Artisan::call('notifications:digest');

        $this->assertSame([], $this->delivered($channel));
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_the_reminder_can_be_switched_off_and_on_again(): void
    {
        $channel = $this->reminderRule(hour: 8);
        $this->apply($this->vacancy('offer-1'), '2026-12-04');
        $rule = NotificationRuleModel::query()->sole();

        $this->patch(route('notifications.rules.update', $rule->id), $this->rule($channel, ['enabled' => false]))->assertSessionHas('success');
        $this->moveTo('2026-12-12 07:10:00');
        Artisan::call('notifications:digest');
        $this->assertSame([], $this->delivered($channel));

        $this->patch(route('notifications.rules.update', $rule->id), $this->rule($channel, ['enabled' => true]))->assertSessionHas('success');
        Artisan::call('notifications:digest');
        $this->assertCount(1, $this->delivered($channel));
    }

    public function test_the_reminder_is_a_daily_rule_of_its_own(): void
    {
        $channel = $this->channel();

        $this->post(route('notifications.rules.store'), $this->rule($channel, ['event_types' => ['search_reminder', 'new_match']]))->assertSessionHas('error');
        $this->post(route('notifications.rules.store'), $this->rule($channel, ['delivery_mode' => 'immediate']))->assertSessionHas('error');

        $this->assertDatabaseCount('notification_rules', 0);
    }

    /**
     * Moves the clock of the test and the system clock that the notification services hold.
     */
    private function moveTo(string $moment): void
    {
        $this->clock->travelTo($moment);
        CarbonImmutable::setTestNow($this->clock->now());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return string the cluster id
     */
    private function vacancy(string $externalId, array $overrides = []): string
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => "https://jobs.example.test/{$externalId}", 'employerName' => "Employer of {$externalId}", ...$overrides]);

        return JobClusterRecord::query()->where('representative_listing_id', $this->listingId($externalId))->sole()->id;
    }

    private function listingId(string $externalId): string
    {
        return SourceListing::query()->where('external_id', $externalId)->sole()->id;
    }

    /**
     * @return TestResponse<Response>
     */
    private function apply(string $clusterId, string $appliedOn): TestResponse
    {
        return $this->post(route('workflow.status', $clusterId), ['status' => 'applied', 'applied_on' => $appliedOn])->assertSessionHasNoErrors();
    }

    private function takeDown(string $externalId, string $at): void
    {
        app(ListingRepository::class)->changeStatus($this->listingId($externalId), LifecycleStatus::Active, LifecycleStatus::Removed, 'test', null, new DateTimeImmutable($at.'+00:00'));
    }

    private function followUpOf(string $clusterId): ?string
    {
        return UserJobStateRecord::query()->where('cluster_id', $clusterId)->sole()->follow_up_on?->format('Y-m-d');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function followUps(): array
    {
        return $this->get(route('dashboard'))->assertOk()->inertiaProps('mySearch.followUps');
    }

    private function channel(): string
    {
        return app(CreateNotificationChannel::class)(
            userId: $this->user->id,
            type: ChannelType::DiscordWebhook,
            name: 'My channel',
            webhookUrl: 'https://discord.com/api/webhooks/123456789012345678/webhookSecretTokenForTest',
        )->channel->id;
    }

    /**
     * @return string the channel id
     */
    private function reminderRule(int $hour): string
    {
        $channel = $this->channel();
        $this->post(route('notifications.rules.store'), $this->rule($channel, ['digest_hour' => $hour]))->assertSessionHas('success');
        $this->assertSame(1, NotificationRuleModel::query()->count());

        return $channel;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rule(string $channel, array $overrides = []): array
    {
        return [
            'channel_id' => $channel, 'role_preset_id' => null, 'event_types' => ['search_reminder'], 'min_score' => 0,
            'delivery_mode' => 'daily_digest', 'digest_hour' => 8, 'quiet_hours_enabled' => false, 'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '07:00', 'quiet_hours_timezone' => 'Europe/Warsaw', 'max_immediate_per_hour' => 5,
            'max_immediate_per_day' => 20, 'material_change_cooldown_minutes' => 360, ...$overrides,
        ];
    }

    /**
     * @return list<string> the text of each message sent to the channel
     */
    private function delivered(string $channel): array
    {
        $messages = [];

        foreach (app(FakeChannelDeliveryTransport::class)->deliveredForChannel($channel) as $message) {
            $messages[] = $message->title."\n".implode("\n", $message->lines)."\n".json_encode($message->embed);
        }

        return $messages;
    }
}
