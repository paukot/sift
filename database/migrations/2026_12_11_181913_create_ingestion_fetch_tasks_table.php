<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The durable backlog of detail fetches (docs/04, section 4.3). One row is
     * one reference whose detail page has to be read, either because the
     * listing is new or because its last detail fetch is older than the
     * source's recheck interval.
     *
     * Life of a row: it is created `pending` and not activated (a backlog
     * entry); a run ACTIVATES the most important ones, up to the source's
     * per-run fetch budget (`activated_at`, `not_before`); a fetch job claims
     * it (`running`) and ends it `done`, `failed` or `skipped`. A deferral
     * (closed polling window, rate limit) puts it back to `pending` with a
     * later `not_before` and never touches `attempts`, which counts only real
     * retryable failures.
     *
     * `ingestion_run_id` is the run that last touched a backlog row or that
     * activated it; once activated the owner does not change, so the run that
     * started the work finishes it. The partial unique index allows one open
     * task per (source, external id), so a re-discovered reference refreshes
     * its task instead of adding a second one, and a duplicate job delivery
     * has nothing to duplicate. Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('ingestion_fetch_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->cascadeOnDelete();
            $table->foreignUuid('ingestion_run_id')->constrained('ingestion_runs')->cascadeOnDelete();
            $table->string('external_id', 255);
            $table->text('url');
            $table->string('state', 16)->default('pending');
            $table->smallInteger('priority')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(3);
            $table->timestampTz('not_before')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('dispatched_at')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->jsonb('hints')->default('{}');
            $table->string('last_error_code', 64)->nullable();
            $table->string('outcome', 16)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestampsTz();
            $table->timestampTz('finished_at')->nullable();

            $table->index(['ingestion_run_id', 'state'], 'ingestion_fetch_tasks_run_state_index');
        });

        DB::statement("ALTER TABLE ingestion_fetch_tasks ADD CONSTRAINT ingestion_fetch_tasks_state_check CHECK (state IN ('pending', 'running', 'done', 'failed', 'skipped'))");
        DB::statement("ALTER TABLE ingestion_fetch_tasks ADD CONSTRAINT ingestion_fetch_tasks_outcome_check CHECK (outcome IS NULL OR outcome IN ('created', 'changed', 'unchanged', 'replayed', 'unavailable'))");
        DB::statement("CREATE UNIQUE INDEX ingestion_fetch_tasks_open_unique ON ingestion_fetch_tasks (source_id, external_id) WHERE state IN ('pending', 'running')");
        DB::statement('CREATE INDEX ingestion_fetch_tasks_queue_index ON ingestion_fetch_tasks (source_id, state, priority DESC, not_before)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ingestion_fetch_tasks');
    }
};
