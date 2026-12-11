<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Classified, sanitized failures of a run (docs/05, section 4). The message
     * and context never hold response bodies, descriptions or secrets. The
     * listing reference is an external ID or safe hash, never a URL with a query.
     */
    public function up(): void
    {
        Schema::create('ingestion_errors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ingestion_run_id')->constrained('ingestion_runs')->cascadeOnDelete();
            $table->string('listing_reference', 255)->nullable();
            $table->string('failure_category', 32);
            $table->string('code', 64);
            $table->string('message', 500);
            $table->jsonb('context')->default('{}');
            $table->boolean('retryable')->default(false);
            $table->timestampTz('occurred_at');

            $table->index(['ingestion_run_id', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ingestion_errors');
    }
};
