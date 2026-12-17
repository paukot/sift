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
     * The durable identity of one listing on one source (docs/05, section 5),
     * not a mutable content dump: content lives in immutable snapshots.
     * current_snapshot_id gets its foreign key in the snapshots migration,
     * because listing_snapshots does not exist yet. last_checked_at is the last
     * successful content check, last_seen_at the last sighting in discovery or
     * detail, last_detail_fetched_at the last detail fetch (drives rechecks).
     * list_fingerprint is the digest of the list-page data the last detail
     * fetch was made for: when discovery sees different list data, the detail
     * page is fetched again before the recheck interval ends.
     * missing_run_count counts successive SUCCESSFUL, COMPLETE runs that did
     * not list the listing; failed, partial or truncated runs never change it.
     * removed_at keeps the last removal time even after reactivation; the
     * status history is source_status_events. Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('source_listings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->string('external_id');
            $table->string('canonical_url', 2048);
            $table->foreignUuid('employer_id')->nullable()->constrained('employers')->restrictOnDelete();
            $table->uuid('current_snapshot_id')->nullable();
            $table->string('lifecycle_status', 16)->default('active');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('last_detail_fetched_at')->nullable();
            $table->char('list_fingerprint', 64)->nullable();
            $table->unsignedInteger('missing_run_count')->default(0);
            $table->timestampTz('removed_at')->nullable();
            $table->timestampTz('reactivated_at')->nullable();
            $table->timestampsTz();

            $table->unique(['source_id', 'external_id']);
            $table->unique(['source_id', 'canonical_url']);
            $table->index(['source_id', 'lifecycle_status']);
            $table->index(['source_id', 'last_seen_at']);
            $table->index('employer_id');
        });

        DB::statement("ALTER TABLE source_listings ADD CONSTRAINT source_listings_lifecycle_status_check CHECK (lifecycle_status IN ('active', 'stale', 'removed'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('source_listings');
    }
};
