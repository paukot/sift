<?php

namespace Tests\Feature\Operations;

use App\Models\User;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CapturesLogs;
use Tests\Support\OperatesSources;
use Tests\TestCase;

class QuarantinePagesTest extends TestCase
{
    use CapturesLogs, OperatesSources, RefreshDatabase;

    private const NOW = '2026-12-11 12:00:30';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt(self::NOW);
        $this->seedSources();
    }

    public function test_guests_and_non_admins_cannot_view_or_discard_quarantine_records(): void
    {
        $run = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');
        $record = QuarantinedRecord::factory()->create([
            'source_id' => $run->source_id,
            'ingestion_run_id' => $run->id,
        ]);

        $this->get(route('operations.quarantine.index'))->assertRedirect(route('login'));
        $this->post(route('operations.quarantine.discard', $record->id), ['note' => 'Ignore'])->assertRedirect(route('login'));

        config(['sift.admin.email' => self::ADMIN_EMAIL]);
        $this->actingAs(User::factory()->create(['email' => 'intruder@sift.test']));

        $this->get(route('operations.quarantine.index'))->assertForbidden();
        $this->post(route('operations.quarantine.discard', $record->id), ['note' => 'Ignore'])->assertForbidden();
    }

    public function test_index_lists_only_open_records_filterable_by_source_and_paginated(): void
    {
        $fakeRun = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');
        $otherRun = $this->runOf('no_fluff_jobs', IngestionRunStatus::Blocked, '2026-12-11 12:00:00+00');

        for ($i = 0; $i < 52; $i++) {
            QuarantinedRecord::factory()->create([
                'source_id' => $fakeRun->source_id,
                'ingestion_run_id' => $fakeRun->id,
                'external_id' => "fake-{$i}",
                'last_seen_at' => sprintf('2026-12-11 11:%02d:00+00', $i),
            ]);
        }

        $other = QuarantinedRecord::factory()->create([
            'source_id' => $otherRun->source_id,
            'ingestion_run_id' => $otherRun->id,
            'external_id' => 'nfj-1',
            'last_seen_at' => '2026-12-11 12:00:00+00',
        ]);

        QuarantinedRecord::factory()->create([
            'source_id' => $fakeRun->source_id,
            'ingestion_run_id' => $fakeRun->id,
            'external_id' => 'already-resolved',
            'status' => QuarantineStatus::Resolved,
            'resolved_at' => '2026-12-11 12:00:00+00',
        ]);

        $this->signInAsAdmin();

        $first = $this->get(route('operations.quarantine.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Operations/Quarantine')
                ->where('totalOpen', 53)
                ->has('records.items', 50)
                ->where('records.items.0.id', $other->id)
                ->where('records.pagination.previousUrl', null)
                ->where('records.pagination.total', 53)
                ->whereNot('records.pagination.nextUrl', null)
            );

        /** @var array<string, mixed> $firstPageData */
        $firstPageData = $first->viewData('page');

        $this->get((string) $firstPageData['props']['records']['pagination']['nextUrl'])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('records.items', 3)
                ->where('records.pagination.page', 2)
            );

        $this->get(route('operations.quarantine.index', ['source' => 'no_fluff_jobs']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedSource', 'no_fluff_jobs')
                ->has('records.items', 1)
                ->where('records.items.0.id', $other->id)
            );
    }

    public function test_the_page_size_is_chosen_with_per_page_and_the_range_follows_it(): void
    {
        $source = $this->source('fake_source');

        for ($i = 0; $i < 23; $i++) {
            QuarantinedRecord::factory()->create(['source_id' => $source->id, 'status' => 'open', 'last_seen_at' => now()->subMinutes($i)]);
        }

        $this->signInAsAdmin();

        $this->get(route('operations.quarantine.index', ['per_page' => 10, 'source' => 'fake_source']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('records.items', 10)
                ->where('records.pagination.total', 23)
                ->where('records.pagination.lastPage', 3)
                ->where('records.pagination.from', 1)
                ->where('records.pagination.to', 10)
                ->where('records.pagination.lastUrl', fn (string $url): bool => str_contains($url, 'per_page=10') && str_contains($url, 'source=fake_source') && str_contains($url, 'page=3'))
            );

        $this->get(route('operations.quarantine.index', ['per_page' => 10, 'page' => 3]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('records.items', 3)
                ->where('records.pagination.from', 21)
                ->where('records.pagination.to', 23)
            );

        $this->get(route('operations.quarantine.index', ['per_page' => 20]))->assertSessionHasErrors('per_page');
    }

    public function test_discard_validates_note_updates_state_and_logs_audit(): void
    {
        $this->captureLogs();

        $run = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');
        $record = QuarantinedRecord::factory()->create([
            'source_id' => $run->source_id,
            'ingestion_run_id' => $run->id,
            'reason_code' => 'missing_title',
        ]);

        $admin = $this->signInAsAdmin();

        // Missing or invalid note fails validation.
        $this->post(route('operations.quarantine.discard', $record->id), ['note' => '   '])
            ->assertSessionHasErrors('note');
        $this->post(route('operations.quarantine.discard', $record->id), ['note' => 'no'])
            ->assertSessionHasErrors('note');
        $this->post(route('operations.quarantine.discard', $record->id), ['note' => str_repeat('a', 501)])
            ->assertSessionHasErrors('note');

        $this->from(route('operations.quarantine.index'))
            ->post(route('operations.quarantine.discard', $record->id), [
                'note' => 'Legacy archived offer missing required title.',
            ])
            ->assertRedirect(route('operations.quarantine.index'))
            ->assertSessionHas('success');

        $record->refresh();
        $this->assertSame(QuarantineStatus::Discarded, $record->status);
        $this->assertSame('Legacy archived offer missing required title.', $record->resolution_note);
        $this->assertNotNull($record->resolved_at);

        $auditRecords = $this->capturedRecords('operations.quarantine.discarded');
        $this->assertCount(1, $auditRecords);
        $this->assertSame($record->id, $auditRecords[0]->context['quarantine_id'] ?? null);
        $this->assertSame('fake_source', $auditRecords[0]->context['source_code'] ?? null);
        $this->assertSame((string) $admin->getKey(), $auditRecords[0]->context['actor_id'] ?? null);

        // Second discard on the now-closed record fails gracefully with flash error.
        $this->from(route('operations.quarantine.index'))
            ->post(route('operations.quarantine.discard', $record->id), [
                'note' => 'Duplicate discard attempt.',
            ])
            ->assertRedirect(route('operations.quarantine.index'))
            ->assertSessionHas('error');

        $this->post(route('operations.quarantine.discard', (string) Str::uuid7()), [
            'note' => 'Unknown record.',
        ])->assertNotFound();
    }

    public function test_discard_enforces_csrf_token_verification(): void
    {
        $run = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');
        $record = QuarantinedRecord::factory()->create([
            'source_id' => $run->source_id,
            'ingestion_run_id' => $run->id,
        ]);

        $this->signInAsAdmin();

        $this->app->singleton(PreventRequestForgery::class, static function (Application $app): PreventRequestForgery {
            return new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });

        $this->post(route('operations.quarantine.discard', $record->id), [
            '_token' => 'invalid-csrf-token',
            'note' => 'Safe to discard.',
        ])->assertStatus(419);

        $record->refresh();
        $this->assertSame(QuarantineStatus::Open, $record->status);

        $this->from(route('operations.quarantine.index'))
            ->post(route('operations.quarantine.discard', $record->id), [
                '_token' => csrf_token(),
                'note' => 'Verified token discard.',
            ])
            ->assertRedirect(route('operations.quarantine.index'))
            ->assertSessionHas('success');

        $record->refresh();
        $this->assertSame(QuarantineStatus::Discarded, $record->status);
    }

    public function test_dashboard_and_sources_pages_include_listing_and_quarantine_counts_and_links(): void
    {
        $source = $this->source('fake_source');
        $run = $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 12:00:00+00');

        SourceListing::factory()->create([
            'source_id' => $source->id,
            'lifecycle_status' => LifecycleStatus::Active,
        ]);
        SourceListing::factory()->stale()->create([
            'source_id' => $source->id,
        ]);
        QuarantinedRecord::factory()->create([
            'source_id' => $source->id,
            'ingestion_run_id' => $run->id,
        ]);

        $this->signInAsAdmin();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('listingCounts', ['total' => 2, 'active' => 1, 'stale' => 1, 'removed' => 0])
                ->where('openQuarantineCount', 1)
            );

        $this->get(route('operations.sources.index'))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $page->where('sources', function ($sources): bool {
                    foreach ($sources as $row) {
                        if (($row['code'] ?? null) === 'fake_source') {
                            return $row['listingCounts'] === ['total' => 2, 'active' => 1, 'stale' => 1, 'removed' => 0]
                                && $row['urls']['listings'] === '/listings?source=fake_source'
                                && $row['urls']['quarantine'] === '/operations/quarantine?source=fake_source';
                        }
                    }

                    return false;
                });
            });

        $this->get(route('operations.sources.show', 'fake_source'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('source.listingCounts', ['total' => 2, 'active' => 1, 'stale' => 1, 'removed' => 0])
                ->where('source.urls.listings', '/listings?source=fake_source')
                ->where('source.urls.quarantine', '/operations/quarantine?source=fake_source')
            );
    }
}
