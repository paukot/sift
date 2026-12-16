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
     * Cross-source deduplication schema (docs/05, section 7):
     * - `job_clusters` gains merge lineage (`merged_into_cluster_id`, `merged_at`);
     *   absorbing a cluster closes it and moves its memberships via `removed_at`,
     *   keeping membership history and `job_cluster_members_one_current_per_listing_idx` intact.
     * - `dedup_candidates` stores scored unordered pairs (`left_listing_id < right_listing_id`)
     *   keyed by rule version and input hash so a changed snapshot keeps history.
     * - `dedup_overrides` stores admin `same`/`different` decisions with explicit
     *   supersede (`superseded_at IS NULL` unique per user + pair) so history stays auditable.
     */
    public function up(): void
    {
        Schema::table('job_clusters', function (Blueprint $table) {
            $table->foreignUuid('merged_into_cluster_id')->nullable()->constrained('job_clusters')->restrictOnDelete();
            $table->timestampTz('merged_at')->nullable();

            $table->index('merged_into_cluster_id');
        });

        DB::statement("ALTER TABLE job_clusters ADD CONSTRAINT job_clusters_merge_lineage_check CHECK (merged_into_cluster_id IS NULL OR (merged_into_cluster_id <> id AND status = 'closed'))");

        Schema::create('dedup_candidates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('left_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->foreignUuid('right_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->string('rule_version', 32);
            $table->string('input_hash', 64);
            $table->unsignedSmallInteger('score');
            $table->string('proposed_decision', 16);
            $table->jsonb('evidence')->default('{}');
            $table->string('user_decision', 16)->nullable();
            $table->foreignUuid('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['left_listing_id', 'right_listing_id', 'rule_version', 'input_hash'],
                'dedup_candidates_pair_version_hash_unique'
            );
            $table->index(['proposed_decision', 'user_decision', 'score', 'id'], 'dedup_candidates_queue_idx');
            $table->index('left_listing_id');
            $table->index('right_listing_id');
        });

        DB::statement('ALTER TABLE dedup_candidates ADD CONSTRAINT dedup_candidates_pair_order_check CHECK (left_listing_id < right_listing_id)');
        DB::statement('ALTER TABLE dedup_candidates ADD CONSTRAINT dedup_candidates_score_check CHECK (score BETWEEN 0 AND 100)');
        DB::statement("ALTER TABLE dedup_candidates ADD CONSTRAINT dedup_candidates_proposed_check CHECK (proposed_decision IN ('automatic', 'review', 'separate'))");
        DB::statement("ALTER TABLE dedup_candidates ADD CONSTRAINT dedup_candidates_user_decision_check CHECK (user_decision IS NULL OR user_decision IN ('same', 'different', 'skipped'))");

        Schema::create('dedup_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('left_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->foreignUuid('right_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('reason', 500);
            $table->jsonb('prior_evidence')->default('{}');
            $table->timestampTz('superseded_at')->nullable();
            $table->timestampTz('created_at');

            $table->index('user_id');
        });

        DB::statement('ALTER TABLE dedup_overrides ADD CONSTRAINT dedup_overrides_pair_order_check CHECK (left_listing_id < right_listing_id)');
        DB::statement("ALTER TABLE dedup_overrides ADD CONSTRAINT dedup_overrides_kind_check CHECK (kind IN ('same', 'different'))");
        DB::statement('CREATE UNIQUE INDEX dedup_overrides_active_unique_idx ON dedup_overrides (user_id, left_listing_id, right_listing_id) WHERE superseded_at IS NULL');
        DB::statement('CREATE INDEX dedup_overrides_active_pair_idx ON dedup_overrides (left_listing_id, right_listing_id) WHERE superseded_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dedup_overrides');
        Schema::dropIfExists('dedup_candidates');

        DB::statement('ALTER TABLE job_clusters DROP CONSTRAINT IF EXISTS job_clusters_merge_lineage_check');

        Schema::table('job_clusters', function (Blueprint $table) {
            $table->dropForeign(['merged_into_cluster_id']);
            $table->dropIndex(['merged_into_cluster_id']);
            $table->dropColumn(['merged_into_cluster_id', 'merged_at']);
        });
    }
};
