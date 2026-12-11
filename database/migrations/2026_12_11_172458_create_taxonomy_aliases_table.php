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
     * Aliases belong to one dictionary version and are rewritten for each new
     * version, so an old version can still be inspected. `context` limits an
     * alias to one kind of field (for example technology_field) and
     * `source_scope` to one source code. `confidence` is the trust placed in a
     * match before the normalizer adjusts it. Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('taxonomy_aliases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('term_id')->constrained('taxonomy_terms')->restrictOnDelete();
            $table->foreignUuid('version_id')->constrained('taxonomy_versions')->restrictOnDelete();
            $table->string('alias');
            $table->string('normalized_alias');
            $table->string('language', 3);
            $table->string('match_mode', 16);
            $table->string('context', 32)->nullable();
            $table->string('source_scope', 64)->nullable();
            $table->unsignedSmallInteger('confidence')->default(95);

            $table->index(['version_id', 'normalized_alias', 'match_mode'], 'taxonomy_aliases_lookup_idx');
            $table->index('term_id');
        });

        DB::statement("ALTER TABLE taxonomy_aliases ADD CONSTRAINT taxonomy_aliases_language_check CHECK (language IN ('pl', 'en', 'any'))");
        DB::statement("ALTER TABLE taxonomy_aliases ADD CONSTRAINT taxonomy_aliases_match_mode_check CHECK (match_mode IN ('exact_phrase', 'token'))");
        DB::statement('ALTER TABLE taxonomy_aliases ADD CONSTRAINT taxonomy_aliases_confidence_check CHECK (confidence BETWEEN 1 AND 100)');
        DB::statement("ALTER TABLE taxonomy_aliases ADD CONSTRAINT taxonomy_aliases_normalized_check CHECK (normalized_alias <> '')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('taxonomy_aliases');
    }
};
