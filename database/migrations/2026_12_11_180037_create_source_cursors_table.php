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
     * Durable discovery position of one source (docs/05, section 4). The row
     * is rewritten after every committed discovery page, in the same
     * transaction as the page, so a retry resumes where the last committed page
     * ended instead of restarting. `value` holds the adapter's opaque cursor
     * plus the bookkeeping Ingestion needs (the run that owns the pass, the
     * progress tallies of that run, whether the pass completed). `version` is
     * an optimistic lock: a writer that read an older version is rejected.
     * Shared market data: no tenant_id.
     */
    public function up(): void
    {
        Schema::create('source_cursors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('sources')->cascadeOnDelete();
            $table->string('kind', 32);
            $table->jsonb('value')->default('{}');
            $table->string('adapter_version', 64)->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();

            $table->unique(['source_id', 'kind']);
        });

        DB::statement("ALTER TABLE source_cursors ADD CONSTRAINT source_cursors_kind_check CHECK (kind IN ('discovery'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('source_cursors');
    }
};
