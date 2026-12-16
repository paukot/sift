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
     * The companies a user has blocked: personal curation, so it belongs to the
     * workflow module. The identity is the normalized employer name, the same
     * form that identifies a stored employer, so a block also covers an employer
     * that is first seen after the block was made. employer_id records the
     * stored employer known at that moment and is not needed to apply a block.
     * Nothing is deleted or re-evaluated: blocking is applied when data is read,
     * so removing the row brings everything back.
     */
    public function up(): void
    {
        Schema::create('employer_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('employer_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->string('normalized_name');
            $table->string('display_name');
            $table->string('reason', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'normalized_name']);
            $table->index('employer_id');
        });

        DB::statement("ALTER TABLE employer_blocks ADD CONSTRAINT employer_blocks_normalized_name_check CHECK (normalized_name <> '')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employer_blocks');
    }
};
