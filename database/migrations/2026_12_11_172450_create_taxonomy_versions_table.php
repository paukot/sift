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
     * One row per materialised dictionary version of a bundle (docs/05,
     * section 6). `version` counts up per bundle; the human label of the
     * in-code dictionary ("core-1") is kept in `notes`. The partial unique
     * index allows at most one active version per bundle. Shared market data:
     * no tenant_id.
     */
    public function up(): void
    {
        Schema::create('taxonomy_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('bundle', 64);
            $table->unsignedInteger('version');
            $table->string('status', 16);
            $table->string('content_hash', 64);
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('activated_at')->nullable();

            $table->unique(['bundle', 'version']);
        });

        DB::statement("CREATE UNIQUE INDEX taxonomy_versions_one_active_idx ON taxonomy_versions (bundle) WHERE status = 'active'");
        DB::statement("ALTER TABLE taxonomy_versions ADD CONSTRAINT taxonomy_versions_status_check CHECK (status IN ('draft', 'active', 'retired'))");
        DB::statement('ALTER TABLE taxonomy_versions ADD CONSTRAINT taxonomy_versions_version_check CHECK (version > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('taxonomy_versions');
    }
};
