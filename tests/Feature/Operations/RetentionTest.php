<?php

namespace Tests\Feature\Operations;

use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AnalyticsFixtures;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

final class RetentionTest extends TestCase
{
    use AnalyticsFixtures;
    use RefreshDatabase;
    use RunsArtisanCommands;

    private const PROSE = 'We are looking for a developer who enjoys testing.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMarket();

        $this->posting('old', $this->source, '2026-12-10', ['externalId' => 'old', 'description' => self::PROSE]);
        $this->posting('old', $this->source, '2026-12-11', ['externalId' => 'old', 'description' => self::PROSE.' Now remote.', 'title' => 'Senior PHP Developer II']);
        $this->posting('other', $this->boardB, '2026-12-11', ['externalId' => 'other', 'description' => self::PROSE]);
    }

    public function test_the_sweep_redacts_superseded_text_past_retention_and_keeps_the_current_version(): void
    {
        config(['sift.retention.normalized_days' => 30]);
        $this->clock->travelTo('2027-02-01 12:00:00');

        $this->assertSame(0, Artisan::call('retention:purge'));

        $snapshots = DB::table('listing_snapshots')->where('source_listing_id', $this->listings['old'])->orderBy('snapshot_number')->get();
        $this->assertNull($snapshots[0]->description);
        $this->assertSame('{}', $snapshots[0]->source_attributes);
        $this->assertSame('Senior PHP Developer', $snapshots[0]->title);
        $this->assertSame(self::PROSE.' Now remote.', $snapshots[1]->description);
        $this->assertSame(0, DB::table('listing_observations')->count());

        $log = DB::table('retention_runs')->sole();
        $this->assertSame('scheduled', $log->kind);
        $this->assertSame(1, json_decode($log->counts, true)['snapshots_redacted']);
    }

    public function test_a_stricter_source_policy_wins_over_the_global_retention(): void
    {
        SourcePolicyRecord::query()->where('source_id', $this->source->id)->update(['normalized_retention_days' => 7]);
        $this->clock->travelTo('2027-01-15 12:00:00');

        Artisan::call('retention:purge');

        $this->assertSame(1, DB::table('listing_snapshots')->where('source_listing_id', $this->listings['old'])->whereNull('description')->count());
    }

    public function test_finished_notification_payloads_expire_but_the_row_that_prevents_a_second_alert_stays(): void
    {
        $this->outbox('sent', 'SENT', '2026-12-01 09:00:00', ['title' => 'Old alert']);
        $this->outbox('waiting', 'PENDING', '2026-12-01 09:00:00', ['title' => 'Not sent yet']);
        $this->clock->travelTo('2027-04-01 12:00:00');

        Artisan::call('retention:purge');

        $this->assertSame('{}', DB::table('notification_outbox')->where('idempotency_key', 'sent')->value('payload'));
        $this->assertStringContainsString('Not sent yet', DB::table('notification_outbox')->where('idempotency_key', 'waiting')->value('payload'));
    }

    public function test_revoking_a_source_stops_it_and_deletes_its_stored_text(): void
    {
        $url = (string) DB::table('source_listings')->where('id', $this->listings['old'])->value('canonical_url');
        $this->outbox('mention', 'PENDING', '2026-12-11 09:00:00', ['source_links' => [['url' => $url]]]);
        $this->outbox('unrelated', 'PENDING', '2026-12-11 09:00:00', ['title' => 'Elsewhere']);
        $this->clock->travelTo('2026-12-13 12:00:00');

        $this->command('sources:revoke', ['source' => 'board_a', '--reason' => 'Terms changed', '--force' => true])->assertSuccessful();

        $policy = app(GetEffectivePolicy::class)('board_a');
        $this->assertSame(SourcePolicyStatus::Revoked, $policy?->terms->status);
        $this->assertFalse($policy->terms->permissions->automatedAccess);
        $this->assertFalse((bool) DB::table('sources')->where('code', 'board_a')->value('enabled'));

        $this->assertSame(0, DB::table('listing_snapshots')->where('source_listing_id', $this->listings['old'])->whereNotNull('description')->count());
        $this->assertSame(self::PROSE, DB::table('listing_snapshots')->where('source_listing_id', $this->listings['other'])->value('description'));
        $this->assertSame('removed', DB::table('source_listings')->where('id', $this->listings['old'])->value('lifecycle_status'));
        $this->assertSame('active', DB::table('source_listings')->where('id', $this->listings['other'])->value('lifecycle_status'));

        $mention = DB::table('notification_outbox')->where('idempotency_key', 'mention')->first();
        $this->assertNotNull($mention);
        $this->assertSame(['PERMANENT_FAILURE', '{}', 'content_purged'], [$mention->status, $mention->payload, $mention->last_error_code]);
        $this->assertSame('PENDING', DB::table('notification_outbox')->where('idempotency_key', 'unrelated')->value('status'));
        $this->assertSame('Terms changed', DB::table('retention_runs')->where('kind', 'revocation')->value('reason'));

        $this->buildFacts('2026-12-13', '2026-12-13');
        $this->assertSame(0, (int) DB::table('daily_market_facts')->where('source_code', 'board_a')->sum('removed_count'), 'A revocation is not a market removal.');
    }

    public function test_an_updated_catalog_does_not_undo_a_revocation(): void
    {
        $this->seedCatalogSource('just_join_it');
        Artisan::call('sources:revoke', ['source' => 'just_join_it', '--reason' => 'Asked to stop', '--force' => true]);

        $this->command('sources:publish-policy', ['source' => 'just_join_it'])->expectsOutputToContain('revoked, left alone')->assertSuccessful();

        $this->assertSame(SourcePolicyStatus::Revoked, app(GetEffectivePolicy::class)('just_join_it')?->terms->status);
    }

    public function test_revocation_asks_first_and_needs_a_reason(): void
    {
        $this->command('sources:revoke', ['source' => 'board_a'])->assertExitCode(2);
        $this->command('sources:revoke', ['source' => 'board_a', '--reason' => 'No'])
            ->expectsConfirmation('Revoke board_a? Its stored descriptions, raw files and quarantine records are deleted and cannot be restored.', 'no')
            ->assertSuccessful();

        $this->assertSame(SourcePolicyStatus::Approved, app(GetEffectivePolicy::class)('board_a')?->terms->status);
    }

    private function seedCatalogSource(string $code): void
    {
        DB::table('sources')->insert([
            'id' => (string) Str::uuid7(), 'code' => $code, 'name' => $code, 'base_url' => 'https://example.test',
            'enabled' => false, 'health_status' => 'unknown', 'policy_status' => 'UNREVIEWED',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Artisan::call('sources:publish-policy', ['source' => $code]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function outbox(string $key, string $status, string $createdAt, array $payload): void
    {
        $channelId = DB::table('notification_channels')->value('id');

        if ($channelId === null) {
            $channelId = (string) Str::uuid7();
            DB::table('notification_channels')->insert([
                'id' => $channelId, 'user_id' => $this->owner->id, 'type' => 'discord_webhook', 'name' => 'Alerts',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('notification_outbox')->insert([
            'id' => (string) Str::uuid7(), 'user_id' => $this->owner->id, 'channel_id' => $channelId,
            'event_type' => 'new_match', 'event_version' => 'v1', 'idempotency_key' => $key, 'status' => $status,
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES), 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }
}
