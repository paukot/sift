<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Working set of one run: every external id its discovery saw, so that
     * listing lifecycle can tell what is missing once the run is complete. It
     * is run-scoped and bounded by the source's size, kept out of the queue
     * payload on purpose, and meant to be cleared when the run is finalised
     * (rows also vanish with their run). Re-recording an id is a no-op.
     */
    public function up(): void
    {
        Schema::create('ingestion_run_seen_listings', function (Blueprint $table) {
            $table->foreignUuid('ingestion_run_id')->constrained('ingestion_runs')->cascadeOnDelete();
            $table->string('external_id', 255);

            $table->primary(['ingestion_run_id', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ingestion_run_seen_listings');
    }
};
