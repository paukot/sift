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
     * An observation is the lightweight record of one check of one listing in
     * one run (docs/05, section 5). The unique key (listing, run, kind) makes a
     * replayed record a no-op at the database level: one discovery sighting and
     * at most one detail check per listing per run. `kind` is an addition to
     * the data model document. Change events and status events are append-only
     * history. Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('listing_observations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->foreignUuid('ingestion_run_id')->constrained('ingestion_runs')->restrictOnDelete();
            $table->string('kind', 16);
            $table->timestampTz('observed_at');
            $table->string('result', 16);
            $table->string('content_hash', 64)->nullable();
            $table->foreignUuid('snapshot_id')->nullable()->constrained('listing_snapshots')->restrictOnDelete();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('availability_signal', 64)->nullable();
            $table->timestampsTz();

            $table->unique(['source_listing_id', 'ingestion_run_id', 'kind'], 'listing_observations_listing_run_kind_unique');
            $table->index(['source_listing_id', 'observed_at']);
            $table->index('ingestion_run_id');
            $table->index('snapshot_id');
        });

        DB::statement("ALTER TABLE listing_observations ADD CONSTRAINT listing_observations_kind_check CHECK (kind IN ('discovery', 'detail'))");
        DB::statement("ALTER TABLE listing_observations ADD CONSTRAINT listing_observations_result_check CHECK (result IN ('present', 'absent', 'blocked', 'malformed', 'unavailable'))");

        Schema::create('listing_change_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->foreignUuid('old_snapshot_id')->nullable()->constrained('listing_snapshots')->restrictOnDelete();
            $table->foreignUuid('new_snapshot_id')->constrained('listing_snapshots')->restrictOnDelete();
            $table->string('field_code', 32);
            $table->jsonb('old_value')->nullable();
            $table->jsonb('new_value')->nullable();
            $table->string('materiality', 16);
            $table->timestampTz('detected_at');
            $table->timestampsTz();

            $table->index(['source_listing_id', 'detected_at']);
            $table->index('new_snapshot_id');
            $table->index('old_snapshot_id');
        });

        DB::statement("ALTER TABLE listing_change_events ADD CONSTRAINT listing_change_events_materiality_check CHECK (materiality IN ('material', 'minor'))");

        Schema::create('source_status_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('reason_code', 64);
            $table->foreignUuid('ingestion_run_id')->nullable()->constrained('ingestion_runs')->restrictOnDelete();
            $table->timestampTz('occurred_at');
            $table->timestampsTz();

            $table->index(['source_listing_id', 'occurred_at']);
            $table->index('ingestion_run_id');
        });

        DB::statement("ALTER TABLE source_status_events ADD CONSTRAINT source_status_events_from_check CHECK (from_status IS NULL OR from_status IN ('active', 'stale', 'removed'))");
        DB::statement("ALTER TABLE source_status_events ADD CONSTRAINT source_status_events_to_check CHECK (to_status IN ('active', 'stale', 'removed'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('source_status_events');
        Schema::dropIfExists('listing_change_events');
        Schema::dropIfExists('listing_observations');
    }
};
