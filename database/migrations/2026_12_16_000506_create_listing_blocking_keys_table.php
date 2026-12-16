<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Blocking keys for cross-source candidate generation (docs/06, section 8).
     * Each listing's keys are rebuilt idempotently when its current snapshot
     * changes, and queried via `(version, key_kind, key_hash)` without an
     * all-pairs comparison.
     */
    public function up(): void
    {
        Schema::create('listing_blocking_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_listing_id')->constrained('source_listings')->cascadeOnDelete();
            $table->foreignUuid('snapshot_id')->constrained('listing_snapshots')->cascadeOnDelete();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->string('version', 32);
            $table->string('key_kind', 32);
            $table->string('key_hash', 64);
            $table->timestampTz('created_at');

            $table->unique(
                ['source_listing_id', 'version', 'key_kind', 'key_hash'],
                'listing_blocking_keys_unique'
            );
            $table->index(
                ['version', 'key_kind', 'key_hash', 'source_listing_id'],
                'listing_blocking_keys_lookup_idx'
            );
            $table->index('snapshot_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('listing_blocking_keys');
    }
};
