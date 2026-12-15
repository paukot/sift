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
     * The personal feed read model (docs/04, section 8; docs/05, section 8):
     * one row per user and cluster, rebuilt from evaluations, clusters and
     * listings and safe to rebuild at any time. It holds the best current match
     * of the user's active presets and display-ready columns of the cluster's
     * representative listing, so the feed query needs no joins.
     *
     * Times are stored in whole seconds so the stored order equals the
     * FeedRankKey order exactly. workflow_status belongs to the workflow
     * module: a rebuild never overwrites it, and it is unconstrained here
     * because that module owns the set of statuses. source_count counts live
     * member listings. Feed ordering index: score desc, published desc (null
     * last), first seen desc, cluster id asc, per user.
     */
    public function up(): void
    {
        Schema::create('cluster_feed_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->foreignUuid('representative_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->foreignUuid('representative_snapshot_id')->constrained('listing_snapshots')->restrictOnDelete();
            $table->foreignUuid('best_evaluation_id')->constrained('match_evaluations')->restrictOnDelete();
            $table->foreignUuid('preset_id')->constrained('role_presets')->restrictOnDelete();
            $table->foreignUuid('preset_version_id')->constrained('role_preset_versions')->restrictOnDelete();
            $table->string('preset_name', 120);
            $table->unsignedSmallInteger('score');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('material_change_at')->nullable();
            $table->string('cluster_status', 16);
            $table->string('workflow_status', 24)->default('new');
            $table->unsignedSmallInteger('source_count');
            $table->jsonb('source_codes')->default('[]');
            $table->string('title', 1024);
            $table->string('employer_name')->nullable();
            $table->string('role_code', 100)->nullable();
            $table->string('seniority_code', 100)->nullable();
            $table->string('work_mode', 16)->nullable();
            $table->boolean('has_salary');
            $table->bigInteger('salary_max_minor')->nullable();
            $table->char('salary_currency', 3)->nullable();
            $table->string('salary_period', 16)->nullable();
            $table->jsonb('technologies')->default('[]');
            $table->string('projection_version', 16);
            $table->timestampTz('projected_at');

            $table->unique(['user_id', 'cluster_id']);
            $table->index('cluster_id');
            $table->index('best_evaluation_id');
            $table->index(['user_id', 'workflow_status']);
            $table->index(['user_id', 'preset_id']);
        });

        DB::statement('ALTER TABLE cluster_feed_items ADD CONSTRAINT cluster_feed_items_score_check CHECK (score BETWEEN 0 AND 100)');
        DB::statement("ALTER TABLE cluster_feed_items ADD CONSTRAINT cluster_feed_items_cluster_status_check CHECK (cluster_status IN ('active', 'closed'))");
        DB::statement('CREATE INDEX cluster_feed_items_order_idx ON cluster_feed_items (user_id, score DESC, published_at DESC NULLS LAST, first_seen_at DESC, cluster_id ASC)');
        DB::statement('CREATE INDEX cluster_feed_items_source_codes_idx ON cluster_feed_items USING gin (source_codes)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cluster_feed_items');
    }
};
