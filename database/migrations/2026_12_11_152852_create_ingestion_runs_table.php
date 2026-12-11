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
     * One row per ingestion run (docs/05, section 4). The unique
     * idempotency_key (`source:{code}:{slot}`) is the final defence against two
     * runs for one scheduled slot or one redelivered job. Phase 1 stores
     * counters and errors only; listings are not persisted. Shared market data:
     * no tenant_id.
     */
    public function up(): void
    {
        Schema::create('ingestion_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->foreignUuid('source_policy_id')->constrained('source_policies')->restrictOnDelete();
            $table->string('adapter_version', 64)->nullable();
            $table->uuid('correlation_id');
            $table->string('trigger', 16);
            $table->string('status', 16);
            $table->string('idempotency_key')->unique();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('requests_count')->default(0);
            $table->unsignedInteger('discovered_count')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('changed_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->jsonb('metrics')->default('{}');
            $table->timestampsTz();

            $table->index(['source_id', 'started_at', 'status']);
            $table->index(['source_id', 'created_at']);
        });

        DB::statement("ALTER TABLE ingestion_runs ADD CONSTRAINT ingestion_runs_trigger_check CHECK (trigger IN ('scheduled', 'manual'))");
        DB::statement("ALTER TABLE ingestion_runs ADD CONSTRAINT ingestion_runs_status_check CHECK (status IN ('queued', 'running', 'succeeded', 'failed', 'blocked', 'cancelled', 'partial'))");
        DB::statement('ALTER TABLE ingestion_runs ADD CONSTRAINT ingestion_runs_finished_after_started_check CHECK (finished_at IS NULL OR started_at IS NULL OR finished_at >= started_at)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ingestion_runs');
    }
};
