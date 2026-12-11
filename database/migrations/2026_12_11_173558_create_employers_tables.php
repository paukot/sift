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
     * Employers are shared market data (docs/05, section 6): no tenant_id. The
     * normalized name is the identity, so two sources that spell a company
     * the same way after normalization share one row. An alias records how one
     * source spelled the name; (source_id, normalized_alias) is unique so a
     * replayed record cannot add a second alias.
     */
    public function up(): void
    {
        Schema::create('employers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('canonical_name');
            $table->string('normalized_name')->unique();
            $table->string('domain')->nullable();
            $table->char('country', 2)->nullable();
            $table->boolean('is_agency')->nullable();
            $table->timestampsTz();
        });

        Schema::create('employer_aliases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employer_id')->constrained('employers')->restrictOnDelete();
            $table->foreignUuid('source_id')->constrained('sources')->restrictOnDelete();
            $table->string('alias');
            $table->string('normalized_alias');
            $table->unsignedSmallInteger('confidence')->default(100);
            $table->boolean('verified_by_user')->default(false);
            $table->timestampsTz();

            $table->unique(['source_id', 'normalized_alias']);
            $table->index('employer_id');
        });

        DB::statement('ALTER TABLE employer_aliases ADD CONSTRAINT employer_aliases_confidence_check CHECK (confidence BETWEEN 0 AND 100)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employer_aliases');
        Schema::dropIfExists('employers');
    }
};
