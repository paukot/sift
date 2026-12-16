<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Allows `origin = 'merge'` on immutable workflow timeline events and
     * permits `old_status = new_status` specifically for merge audit events
     * (e.g. when both merged clusters carried the same owner status).
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE user_job_state_events DROP CONSTRAINT IF EXISTS user_job_state_events_origin_check');
        DB::statement("ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_origin_check CHECK (origin IN ('manual', 'bulk', 'restore', 'merge'))");

        DB::statement('ALTER TABLE user_job_state_events DROP CONSTRAINT IF EXISTS user_job_state_events_change_check');
        DB::statement("ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_change_check CHECK (old_status <> new_status OR origin = 'merge')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE user_job_state_events DROP CONSTRAINT IF EXISTS user_job_state_events_change_check');
        DB::statement('ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_change_check CHECK (old_status <> new_status)');

        DB::statement('ALTER TABLE user_job_state_events DROP CONSTRAINT IF EXISTS user_job_state_events_origin_check');
        DB::statement("ALTER TABLE user_job_state_events ADD CONSTRAINT user_job_state_events_origin_check CHECK (origin IN ('manual', 'bulk', 'restore'))");
    }
};
