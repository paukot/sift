<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES = "'new', 'seen', 'saved', 'shortlisted', 'applied', 'interviewing', 'offer', 'rejected', 'withdrawn', 'dismissed', 'archived'";

    /**
     * Run the migrations.
     *
     * The private workflow (docs/05, section 9). Everything here belongs to a
     * user and a vacancy cluster, never to a source listing: a listing can be
     * removed, a cluster closed, and the state, notes and tags stay. Nothing
     * from this module is copied onto a listing or a cluster. The one exception
     * is the status mirrored into cluster_feed_items for filtering, which the
     * workflow writes and the projection never overwrites.
     *
     * user_job_states holds the current state, created lazily (a vacancy with
     * no row is `new`). user_job_state_events is the immutable timeline of every
     * status change: updates are refused, and deleting is only possible through
     * the cascade that removes a user's data with the user. applied_listing_id
     * is the source listing the user applied through; it is a plain reference
     * and restricts the deletion of that listing, which no code does.
     */
    public function up(): void
    {
        Schema::create('user_job_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->string('status', 24)->default('new');
            $table->foreignUuid('applied_listing_id')->nullable()->constrained('source_listings')->restrictOnDelete();
            $table->timestampTz('saved_at')->nullable();
            $table->timestampTz('applied_at')->nullable();
            $table->timestampTz('dismissed_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('next_action', 200)->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'cluster_id']);
            $table->index('cluster_id');
            $table->index('applied_listing_id');
            $table->index(['user_id', 'status']);
        });

        DB::statement('ALTER TABLE user_job_states ADD CONSTRAINT user_job_states_status_check CHECK (status IN ('.self::STATUSES.'))');
        DB::statement('CREATE INDEX user_job_states_follow_up_idx ON user_job_states (user_id, follow_up_on) WHERE follow_up_on IS NOT NULL');

        Schema::create('user_job_state_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->string('old_status', 24);
            $table->string('new_status', 24);
            $table->string('origin', 16);
            $table->string('reason', 500)->nullable();
            $table->timestampTz('occurred_at');

            $table->index(['user_id', 'cluster_id', 'occurred_at']);
            $table->index('cluster_id');
        });

        DB::statement('ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_old_status_check CHECK (old_status IN ('.self::STATUSES.'))');
        DB::statement('ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_new_status_check CHECK (new_status IN ('.self::STATUSES.'))');
        DB::statement("ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_origin_check CHECK (origin IN ('manual', 'bulk', 'restore'))");
        DB::statement('ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_change_check CHECK (old_status <> new_status)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION user_job_state_events_are_immutable() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'user_job_state_events rows are immutable';
                END IF;

                IF pg_trigger_depth() < 2 THEN
                    RAISE EXCEPTION 'user_job_state_events rows are only deleted together with their user';
                END IF;

                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER user_job_state_events_immutable BEFORE UPDATE OR DELETE ON user_job_state_events FOR EACH ROW EXECUTE FUNCTION user_job_state_events_are_immutable()');

        Schema::create('user_job_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->text('body');
            $table->timestampsTz();

            $table->index(['user_id', 'cluster_id', 'created_at']);
            $table->index('cluster_id');
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('name_key', 160);
            $table->timestampsTz();

            $table->unique(['user_id', 'name_key']);
        });

        Schema::create('user_job_tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('cluster_id')->constrained('job_clusters')->restrictOnDelete();
            $table->foreignUuid('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['tag_id', 'cluster_id']);
            $table->index(['user_id', 'cluster_id']);
            $table->index('cluster_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_job_tags');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('user_job_notes');
        Schema::dropIfExists('user_job_state_events');
        Schema::dropIfExists('user_job_states');

        DB::statement('DROP FUNCTION IF EXISTS user_job_state_events_are_immutable()');
    }
};
