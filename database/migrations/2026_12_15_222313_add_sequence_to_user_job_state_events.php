<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A database-assigned sequence gives the timeline a total order. Several
     * changes can share one timestamp (a bulk action, or a frozen test clock),
     * and neither the time nor a UUID says which came first; the sequence does.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE user_job_state_events ADD COLUMN sequence BIGINT GENERATED ALWAYS AS IDENTITY');
        DB::statement('CREATE UNIQUE INDEX user_job_state_events_sequence_idx ON user_job_state_events (sequence)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS user_job_state_events_sequence_idx');
        DB::statement('ALTER TABLE user_job_state_events DROP COLUMN sequence');
    }
};
