<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per retention sweep or source revocation: what was removed and
     * when, as counts only, so the record outlives the content it describes.
     */
    public function up(): void
    {
        Schema::create('retention_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 16);
            $table->string('source_code', 64)->nullable();
            $table->string('reason', 500)->nullable();
            $table->jsonb('counts');
            $table->timestampTz('ran_at');

            $table->index(['kind', 'ran_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('retention_runs');
    }
};
