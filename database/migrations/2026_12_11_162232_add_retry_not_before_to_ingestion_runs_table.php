<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `retry_not_before` is the earliest time the scheduler may poll the source
     * again after this run, taken from a Retry-After hint. It lives in the
     * database, not in the queue, so it outlasts a job's unique lock and is
     * honoured whether the run was retried or ended.
     */
    public function up(): void
    {
        Schema::table('ingestion_runs', function (Blueprint $table) {
            $table->timestampTz('retry_not_before')->nullable()->after('finished_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ingestion_runs', function (Blueprint $table) {
            $table->dropColumn('retry_not_before');
        });
    }
};
