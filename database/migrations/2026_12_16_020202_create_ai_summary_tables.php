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
     * AI summaries (docs/05, section 10; docs/07, sections 3 and 5). A job is
     * the identity and accounting of one summary; its validated output lives
     * beside it and is deleted with it. Neither stores the input text. The
     * usage table is one row per UTC day and survives purges, so deleting
     * output never gives budget back.
     */
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->timestampsTz();
        });

        Schema::create('ai_summary_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->cascadeOnDelete();
            $table->foreignUuid('snapshot_id')->constrained('listing_snapshots')->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('model', 128);
            $table->string('prompt_version', 64);
            $table->unsignedSmallInteger('schema_version');
            $table->unsignedInteger('policy_version');
            $table->char('language', 2);
            $table->char('input_hash', 64);
            $table->char('cache_key', 64);
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->timestampTz('not_before')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cost_micro_usd')->default(0);
            $table->boolean('cache_hit')->default(false);
            $table->timestampsTz();

            $table->unique(['snapshot_id', 'cache_key']);
            $table->index('source_listing_id');
            $table->index('cache_key');
            $table->index(['status', 'not_before']);
        });

        DB::statement("ALTER TABLE ai_summary_jobs ADD CONSTRAINT ai_summary_jobs_status_check CHECK (status IN ('pending', 'running', 'succeeded', 'failed'))");

        Schema::create('ai_summaries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('job_id')->unique()->constrained('ai_summary_jobs')->cascadeOnDelete();
            $table->foreignUuid('snapshot_id')->constrained('listing_snapshots')->cascadeOnDelete();
            $table->jsonb('output');
            $table->timestampTz('generated_at');
            $table->timestampTz('invalidated_at')->nullable();
            $table->string('invalidation_reason', 64)->nullable();
            $table->timestampsTz();

            $table->index('snapshot_id');
        });

        Schema::create('ai_usage_days', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cost_micro_usd')->default(0);
        });
    }

    /**
     * Reverse the migrations. Summaries can be generated again, so dropping
     * them loses no source data.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_usage_days');
        Schema::dropIfExists('ai_summaries');
        Schema::dropIfExists('ai_summary_jobs');
        Schema::dropIfExists('ai_settings');
    }
};
