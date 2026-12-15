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
     * A cluster is one deduplicated vacancy (docs/05, section 7); every source
     * listing is a current member of exactly one cluster, enforced by a unique
     * partial index over the memberships that have not been removed. For now a
     * listing is its own vacancy (decision `exact`); similarity decisions arrive
     * later. Membership rows are kept when a listing leaves a cluster, with
     * removed_at set, so the history of merges and splits stays readable.
     * Shared market data: no tenant_id. match_evaluations gets its foreign key
     * to clusters here, now that the table exists.
     */
    public function up(): void
    {
        Schema::create('job_clusters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('representative_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->string('status', 16);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_active_at');
            $table->timestampsTz();

            $table->index('status');
            $table->index('representative_listing_id');
        });

        DB::statement("ALTER TABLE job_clusters ADD CONSTRAINT job_clusters_status_check CHECK (status IN ('active', 'closed'))");

        Schema::create('job_cluster_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->string('decision_type', 24);
            $table->string('rule_version', 32);
            $table->unsignedSmallInteger('similarity_score')->nullable();
            $table->jsonb('evidence')->default('{}');
            $table->timestampTz('added_at');
            $table->timestampTz('removed_at')->nullable();

            $table->index(['cluster_id', 'removed_at']);
            $table->index('source_listing_id');
        });

        DB::statement("ALTER TABLE job_cluster_members ADD CONSTRAINT job_cluster_members_decision_check CHECK (decision_type IN ('exact', 'automatic', 'suggested_confirmed', 'manual'))");
        DB::statement('ALTER TABLE job_cluster_members ADD CONSTRAINT job_cluster_members_score_check CHECK (similarity_score IS NULL OR similarity_score BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE job_cluster_members ADD CONSTRAINT job_cluster_members_removal_check CHECK (removed_at IS NULL OR removed_at >= added_at)');
        DB::statement('CREATE UNIQUE INDEX job_cluster_members_one_current_per_listing_idx ON job_cluster_members (source_listing_id) WHERE removed_at IS NULL');

        Schema::table('match_evaluations', function (Blueprint $table) {
            $table->foreign('cluster_id')->references('id')->on('job_clusters')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('match_evaluations', function (Blueprint $table) {
            $table->dropForeign(['cluster_id']);
        });

        Schema::dropIfExists('job_cluster_members');
        Schema::dropIfExists('job_clusters');
    }
};
