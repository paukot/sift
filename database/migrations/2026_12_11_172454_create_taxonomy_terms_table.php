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
     * Canonical terms are stable across dictionary versions: a term is looked
     * up by (type, code), never recreated, and is deactivated rather than
     * deleted when a later dictionary drops it, because snapshots reference
     * it. Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('taxonomy_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 32);
            $table->string('code', 100);
            $table->string('display_name');
            $table->foreignUuid('parent_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();

            $table->unique(['type', 'code']);
        });

        Schema::table('taxonomy_terms', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('taxonomy_terms')->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE taxonomy_terms ADD CONSTRAINT taxonomy_terms_type_check CHECK (type IN ('role', 'technology', 'seniority', 'contract', 'language', 'location', 'work_mode'))"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('taxonomy_terms');
    }
};
