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
     * Raw HTTP bodies retained strictly when the effective source policy allows
     * `store_raw_body` with a positive retention window (docs/05, section 4).
     * Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('raw_source_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->foreignUuid('ingestion_run_id')->constrained('ingestion_runs')->restrictOnDelete();
            $table->string('external_id', 255)->nullable();
            $table->string('canonical_url', 2048);
            $table->char('content_hash', 64);
            $table->string('content_type', 128)->nullable();
            $table->string('storage_key', 512);
            $table->unsignedBigInteger('byte_size');
            $table->jsonb('http_meta')->default('{}');
            $table->timestampTz('retrieved_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('deleted_at')->nullable();
            $table->timestampsTz();

            $table->index(['source_id', 'deleted_at'], 'raw_source_records_source_deleted_index');
            $table->index('content_hash', 'raw_source_records_content_hash_index');
        });

        DB::statement('ALTER TABLE raw_source_records ADD CONSTRAINT raw_source_records_expiry_check CHECK (expires_at >= retrieved_at)');
        DB::statement('CREATE INDEX raw_source_records_active_expires_idx ON raw_source_records (expires_at) WHERE deleted_at IS NULL');

        Schema::table('listing_snapshots', function (Blueprint $table) {
            $table->foreign('raw_record_id')->references('id')->on('raw_source_records')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('listing_snapshots', function (Blueprint $table) {
            $table->dropForeign(['raw_record_id']);
        });

        Schema::dropIfExists('raw_source_records');
    }
};
