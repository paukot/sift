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
     * One row is the deterministic outcome of one listing snapshot against one
     * immutable preset version at one evaluation time (docs/05, section 8;
     * docs/06, section 6). input_hash is the identity of that input (snapshot
     * id and content hash, preset version and hash, dictionary version, matcher
     * and ranking versions, conversion version, evaluation timestamp) and is
     * unique, so a duplicate delivery or a repeated recalculation inserts
     * nothing. History is never rewritten: a trigger refuses deletes and every
     * update except the cluster assignment, which the deduplication step sets
     * after the fact. cluster_id has no foreign key yet: clusters arrive with
     * the deduplication module. Shared references use restrictOnDelete, so a
     * preset version, snapshot or listing with evaluations cannot disappear.
     */
    public function up(): void
    {
        Schema::create('match_evaluations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->restrictOnDelete();
            $table->foreignUuid('snapshot_id')->constrained('listing_snapshots')->restrictOnDelete();
            $table->uuid('cluster_id')->nullable();
            $table->foreignUuid('preset_version_id')->constrained('role_preset_versions')->restrictOnDelete();
            $table->timestampTz('evaluated_at');
            $table->boolean('eligible');
            $table->unsignedSmallInteger('score');
            $table->jsonb('hard_failures')->default('[]');
            $table->jsonb('component_scores')->default('[]');
            $table->jsonb('evidence')->default('{}');
            $table->string('matcher_version', 32);
            $table->string('ranking_version', 32);
            $table->string('dictionary_version', 64);
            $table->char('input_hash', 64);
            $table->timestampTz('created_at');

            $table->unique('input_hash');
            $table->index(['preset_version_id', 'eligible', 'score']);
            $table->index(['source_listing_id', 'evaluated_at']);
            $table->index('snapshot_id');
            $table->index('cluster_id');
        });

        DB::statement('ALTER TABLE match_evaluations ADD CONSTRAINT match_evaluations_score_check CHECK (score BETWEEN 0 AND 100)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION match_evaluations_are_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'match_evaluations rows are never deleted';
                END IF;

                IF (to_jsonb(NEW) - 'cluster_id') IS DISTINCT FROM (to_jsonb(OLD) - 'cluster_id') THEN
                    RAISE EXCEPTION 'match_evaluations rows are immutable except for the cluster assignment';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER match_evaluations_append_only BEFORE UPDATE OR DELETE ON match_evaluations FOR EACH ROW EXECUTE FUNCTION match_evaluations_are_append_only()');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('match_evaluations');

        DB::statement('DROP FUNCTION IF EXISTS match_evaluations_are_append_only()');
    }
};
