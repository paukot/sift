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
     * `relevance` (0-100, ReferenceRelevance) and the board's `source_lastmod`
     * order the fetch backlog within a priority, so the offers that look like
     * matches are fetched first. Existing backlog entries start at 0 and null
     * and take real values at the next discovery. The partial index serves the
     * backlog query (pending entries not yet activated, in backlog order).
     */
    public function up(): void
    {
        Schema::table('ingestion_fetch_tasks', function (Blueprint $table) {
            $table->smallInteger('relevance')->default(0);
            $table->timestampTz('source_lastmod')->nullable();
        });

        DB::statement('ALTER TABLE ingestion_fetch_tasks ADD CONSTRAINT ingestion_fetch_tasks_relevance_check CHECK (relevance BETWEEN 0 AND 100)');
        DB::statement("CREATE INDEX ingestion_fetch_tasks_backlog_index ON ingestion_fetch_tasks (source_id, priority DESC, relevance DESC, source_lastmod DESC NULLS LAST, last_checked_at ASC NULLS FIRST, created_at, id) WHERE state = 'pending' AND activated_at IS NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ingestion_fetch_tasks_backlog_index');

        Schema::table('ingestion_fetch_tasks', function (Blueprint $table) {
            $table->dropColumn(['relevance', 'source_lastmod']);
        });
    }
};
