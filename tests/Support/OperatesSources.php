<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use Database\Seeders\SourceSeeder;

/**
 * Arrangement helpers for the operations pages: the seeded sources, the admin
 * account and ingestion runs at fixed instants. Needs a frozen clock, so the
 * seeded review dates and the staleness of runs do not depend on the real date.
 */
trait OperatesSources
{
    protected const ADMIN_EMAIL = 'admin@sift.test';

    protected function freezeClockAt(string $instant): FrozenClock
    {
        $clock = new FrozenClock($instant);
        $this->app->instance(Clock::class, $clock);

        return $clock;
    }

    protected function seedSources(): void
    {
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
    }

    protected function signInAsAdmin(): User
    {
        config(['sift.admin.email' => self::ADMIN_EMAIL]);

        $admin = User::factory()->admin()->create(['email' => self::ADMIN_EMAIL]);
        $this->actingAs($admin);

        return $admin;
    }

    protected function source(string $code): Source
    {
        return Source::query()->where('code', $code)->firstOrFail();
    }

    /**
     * A run of the source against its open policy version, in the given status.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function runOf(string $code, IngestionRunStatus $status, string $finishedAt, array $attributes = []): IngestionRunRecord
    {
        $source = $this->source($code);
        $final = $status->isTerminal();

        return IngestionRunRecord::factory()->create([
            'source_id' => $source->id,
            'source_policy_id' => $source->openPolicy()->firstOrFail()->id,
            'status' => $status,
            'started_at' => $final ? $finishedAt : null,
            'finished_at' => $final ? $finishedAt : null,
            'created_at' => $finishedAt,
            'updated_at' => $finishedAt,
            ...$attributes,
        ]);
    }
}
