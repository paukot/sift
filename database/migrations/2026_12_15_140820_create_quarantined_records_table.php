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
     * Records that failed parsing, validation or identity checks without
     * blocking other listings in the run. Open records for the same listing
     * and reason collapse into one row with an occurrence counter, and
     * auto-resolve when a subsequent fetch succeeds. Shared market data.
     */
    public function up(): void
    {
        Schema::create('quarantined_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->foreignUuid('ingestion_run_id')->constrained('ingestion_runs')->restrictOnDelete();
            $table->string('external_id', 255)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('stage', 24);
            $table->string('failure_category', 40);
            $table->string('reason_code', 64);
            $table->text('message');
            $table->jsonb('context')->default('{}');
            $table->char('content_hash', 64)->nullable();
            $table->foreignUuid('raw_record_id')->nullable()->constrained('raw_source_records')->restrictOnDelete();
            $table->string('status', 24)->default('open');
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignUuid('resolved_by_run_id')->nullable()->constrained('ingestion_runs')->restrictOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestampsTz();

            $table->index(['source_id', 'status', 'last_seen_at'], 'quarantined_records_source_status_seen_index');
        });

        DB::statement("ALTER TABLE quarantined_records ADD CONSTRAINT quarantined_records_stage_check CHECK (stage IN ('discover', 'fetch', 'parse', 'normalize', 'commit'))");
        DB::statement("ALTER TABLE quarantined_records ADD CONSTRAINT quarantined_records_status_check CHECK (status IN ('open', 'resolved', 'discarded'))");
        DB::statement('ALTER TABLE quarantined_records ADD CONSTRAINT quarantined_records_occurrences_check CHECK (occurrences >= 1)');
        DB::statement("CREATE UNIQUE INDEX quarantined_records_open_identity_unique ON quarantined_records (source_id, external_id, reason_code) WHERE status = 'open' AND external_id IS NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quarantined_records');
    }
};
